/**
 * CMSMS MFA WebAuthn helpers.
 * Captures authenticatorAttachment / transports for display labels.
 * Soft-handles NotAllowedError / InvalidStateError / UnknownError.
 * One enroll button: Hello-friendly platform attempt first, then security key.
 */
(function (global) {
  'use strict';

  function b64urlToBuf(b64url) {
    var pad = '===='.slice(0, (4 - (b64url.length % 4)) % 4);
    var b64 = (b64url + pad).replace(/-/g, '+').replace(/_/g, '/');
    var str = atob(b64);
    var buf = new ArrayBuffer(str.length);
    var view = new Uint8Array(buf);
    for (var i = 0; i < str.length; i++) view[i] = str.charCodeAt(i);
    return buf;
  }

  function bufToB64url(buf) {
    var bytes = new Uint8Array(buf);
    var str = '';
    for (var i = 0; i < bytes.length; i++) str += String.fromCharCode(bytes[i]);
    return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  function publicKeyFromOptions(opts) {
    var pk = Object.assign({}, opts);
    pk.challenge = b64urlToBuf(opts.challenge);
    if (opts.user && opts.user.id) {
      pk.user = Object.assign({}, opts.user, { id: b64urlToBuf(opts.user.id) });
    }
    if (opts.excludeCredentials) {
      pk.excludeCredentials = opts.excludeCredentials.map(function (c) {
        return Object.assign({}, c, { id: b64urlToBuf(c.id) });
      });
    }
    if (opts.allowCredentials) {
      pk.allowCredentials = opts.allowCredentials.map(function (c) {
        return Object.assign({}, c, { id: b64urlToBuf(c.id) });
      });
    }
    return pk;
  }

  function credentialToJson(cred) {
    var response = {};
    if (cred.response.clientDataJSON) {
      response.clientDataJSON = bufToB64url(cred.response.clientDataJSON);
    }
    if (cred.response.attestationObject) {
      response.attestationObject = bufToB64url(cred.response.attestationObject);
    }
    if (cred.response.authenticatorData) {
      response.authenticatorData = bufToB64url(cred.response.authenticatorData);
    }
    if (cred.response.signature) {
      response.signature = bufToB64url(cred.response.signature);
    }
    if (cred.response.userHandle) {
      response.userHandle = bufToB64url(cred.response.userHandle);
    }

    var out = {
      id: cred.id,
      rawId: bufToB64url(cred.rawId),
      type: cred.type,
      response: response,
      authenticatorAttachment: cred.authenticatorAttachment || null,
      transports: [],
      clientExtensionResults: null,
      credentialDeviceType: null
    };

    try {
      if (cred.response && typeof cred.response.getTransports === 'function') {
        out.transports = cred.response.getTransports() || [];
      }
    } catch (e) {
      out.transports = [];
    }

    try {
      if (typeof cred.getClientExtensionResults === 'function') {
        out.clientExtensionResults = cred.getClientExtensionResults() || null;
      }
    } catch (e2) {
      out.clientExtensionResults = null;
    }

    // Some browsers expose device type on the credential (WebAuthn L3-ish).
    if (cred.authenticatorAttachment === 'cross-platform') {
      out.credentialDeviceType = 'multi-device';
    } else if (cred.authenticatorAttachment === 'platform') {
      out.credentialDeviceType = 'single-device';
    }

    return out;
  }

  function mapDomError(err) {
    if (!err) return 'verify_failed';
    if (err.name === 'NotAllowedError') return 'cancelled';
    if (err.name === 'InvalidStateError') return 'already_registered';
    if (err.name === 'UnknownError' || err.name === 'NotSupportedError' || err.name === 'OperationError') {
      return 'save_failed';
    }
    return 'verify_failed';
  }

  function registerUserMessage(code) {
    if (code === 'cancelled') {
      return 'Passkey cancelled. You can try again when ready.';
    }
    if (code === 'unavailable') {
      return 'Passkeys are not available in this browser. Use Chrome or Edge on the admin host.';
    }
    if (code === 'already_registered') {
      return 'A passkey for this account already exists on this authenticator. Remove the old passkey for this site in Windows Settings → Accounts → Passkeys (or Passkey settings), or disable the matching factor here, then try again.';
    }
    if (code === 'save_failed') {
      return 'Windows could not save the passkey. In Chrome or Edge, remove any stale passkeys for this admin hostname under Windows Settings → Accounts → Passkeys, then try again. Security keys can still be registered from the same button.';
    }
    if (code === 'ok') {
      return 'ok';
    }
    return 'Passkey registration failed. Try again in Chrome or Edge. If Windows Hello fails to save, clear stale passkeys for this host in Windows Settings → Accounts → Passkeys.';
  }

  function postForm(url, fields) {
    var body = new URLSearchParams();
    Object.keys(fields).forEach(function (k) { body.set(k, fields[k]); });
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      credentials: 'same-origin',
      body: body.toString()
    }).then(function (r) { return r.json(); });
  }

  function optionsUrlForAttachment(baseUrl, attachment) {
    var url = String(baseUrl || '');
    url = url.replace(/([?&])attachment=[^&]*/g, '$1');
    url = url.replace(/[?&]$/, '');
    url += (url.indexOf('?') >= 0 ? '&' : '?') + 'attachment=' + encodeURIComponent(attachment);
    return url;
  }

  function createWithAttachment(optionsUrl, attachment) {
    var url = optionsUrlForAttachment(optionsUrl, attachment);
    return fetch(url, { credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) {
          throw { name: 'NetworkError' };
        }
        return r.json();
      })
      .then(function (pkOpts) {
        if (!pkOpts || !pkOpts.challenge) {
          throw { name: 'NetworkError' };
        }
        return navigator.credentials.create({ publicKey: publicKeyFromOptions(pkOpts) });
      });
  }

  /**
   * @param {string} optionsUrl
   * @param {string} postUrl
   * @param {string} csrfName
   * @param {string} csrfValue
   * @param {function} done
   * @param {object} [opts] attachment: any|platform|cross-platform (default any), label optional
   */
  function registerPasskey(optionsUrl, postUrl, csrfName, csrfValue, done, opts) {
    opts = opts || {};
    // Omit forced platform / cross-platform so Hello and security keys share one control.
    // For "any", try Hello-friendly platform create first, then roaming security key.
    var requested = opts.attachment || 'any';
    var sequence = requested === 'any' ? ['platform', 'cross-platform'] : [requested];
    if (!window.PublicKeyCredential || !navigator.credentials || !navigator.credentials.create) {
      done(registerUserMessage('unavailable'));
      return;
    }

    var lastCode = 'verify_failed';

    function attempt(index) {
      if (index >= sequence.length) {
        done(registerUserMessage(lastCode));
        return;
      }
      var attachment = sequence[index];
      createWithAttachment(optionsUrl, attachment)
        .then(function (cred) {
          if (!cred) throw { name: 'NotAllowedError' };
          var fields = {
            wa_register: '1',
            credential: JSON.stringify(credentialToJson(cred)),
            attachment: attachment
          };
          if (opts.label) {
            fields.label = String(opts.label);
          }
          fields[csrfName] = csrfValue;
          return postForm(postUrl, fields);
        })
        .then(function (res) {
          if (res && res.ok) {
            done('ok');
            return;
          }
          lastCode = 'verify_failed';
          done((res && res.message) || registerUserMessage('verify_failed'));
        })
        .catch(function (err) {
          lastCode = mapDomError(err);
          // InvalidStateError: authenticator already has this account; do not retry other attachment.
          if (lastCode === 'already_registered') {
            done(registerUserMessage(lastCode));
            return;
          }
          // Cancel / Hello save failure / other: try next attachment when available.
          if (index + 1 < sequence.length && (lastCode === 'cancelled' || lastCode === 'save_failed' || lastCode === 'verify_failed')) {
            attempt(index + 1);
            return;
          }
          done(registerUserMessage(lastCode));
        });
    }

    attempt(0);
  }

  function getWithAttachment(optionsUrl, attachment) {
    var url = optionsUrlForAttachment(optionsUrl, attachment);
    return fetch(url, { credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) {
          throw { name: 'NetworkError' };
        }
        return r.json();
      })
      .then(function (opts) {
        if (!opts || !opts.challenge) {
          throw { name: 'NetworkError' };
        }
        // Empty allowCredentials means this attachment has no enrolled factors; skip.
        if (opts.allowCredentials && opts.allowCredentials.length === 0) {
          var emptyErr = new Error('empty_allow');
          emptyErr.name = 'EmptyAllowCredentials';
          throw emptyErr;
        }
        return navigator.credentials.get({ publicKey: publicKeyFromOptions(opts) });
      });
  }

  /**
   * Challenge assert: try Windows Hello / platform first, then security key.
   * Matches enroll sequencing so Hello is not steered by security-key hints.
   */
  function assertPasskey(optionsUrl, postUrl, onError) {
    if (!window.PublicKeyCredential || !navigator.credentials || !navigator.credentials.get) {
      onError('Passkeys are not available in this browser. Use Chrome or Edge.');
      return;
    }
    var sequence = ['platform', 'cross-platform'];
    var lastCode = 'verify_failed';

    function attempt(index) {
      if (index >= sequence.length) {
        if (lastCode === 'cancelled') {
          onError('Passkey cancelled. You can try again or use an authenticator code.');
          return;
        }
        if (lastCode === 'save_failed') {
          onError('Passkey verification failed on this device. Try Chrome or Edge, or use an authenticator code.');
          return;
        }
        onError('Passkey verification failed.');
        return;
      }
      getWithAttachment(optionsUrl, sequence[index])
        .then(function (cred) {
          if (!cred) throw { name: 'NotAllowedError' };
          return postForm(postUrl, {
            wa_assert: '1',
            credential: JSON.stringify(credentialToJson(cred))
          });
        })
        .then(function (res) {
          if (res && res.ok && res.redirect) {
            window.location = res.redirect;
            return;
          }
          lastCode = 'verify_failed';
          onError((res && res.message) || 'verify_failed');
        })
        .catch(function (err) {
          if (err && err.name === 'EmptyAllowCredentials') {
            attempt(index + 1);
            return;
          }
          lastCode = mapDomError(err);
          // Cancel / device failure: try the other authenticator class when available.
          if (index + 1 < sequence.length && (lastCode === 'cancelled' || lastCode === 'save_failed' || lastCode === 'verify_failed')) {
            attempt(index + 1);
            return;
          }
          if (lastCode === 'cancelled') {
            onError('Passkey cancelled. You can try again or use an authenticator code.');
            return;
          }
          if (lastCode === 'save_failed') {
            onError('Passkey verification failed on this device. Try Chrome or Edge, or use an authenticator code.');
            return;
          }
          onError('Passkey verification failed.');
        });
    }

    attempt(0);
  }

  global.CMSMS_MFA = {
    registerPasskey: registerPasskey,
    assertPasskey: assertPasskey,
    credentialToJson: credentialToJson
  };
})(window);
