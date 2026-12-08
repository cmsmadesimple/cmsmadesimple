/**
 * CMSMS MFA WebAuthn helpers.
 * Captures authenticatorAttachment / transports for display labels.
 * Soft-handles NotAllowedError.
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
    return 'verify_failed';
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

  /**
   * @param {string} optionsUrl
   * @param {string} postUrl
   * @param {string} csrfName
   * @param {string} csrfValue
   * @param {function} done
   * @param {object} [opts] attachment: platform|cross-platform, label optional
   */
  function registerPasskey(optionsUrl, postUrl, csrfName, csrfValue, done, opts) {
    opts = opts || {};
    var attachment = opts.attachment || 'platform';
    if (!window.PublicKeyCredential) {
      done('Passkeys are not available in this browser. Use Chrome or Edge on the admin host.');
      return;
    }
    var url = optionsUrl;
    if (url.indexOf('attachment=') === -1) {
      url += (url.indexOf('?') >= 0 ? '&' : '?') + 'attachment=' + encodeURIComponent(attachment);
    }
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (pkOpts) {
        return navigator.credentials.create({ publicKey: publicKeyFromOptions(pkOpts) });
      })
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
        if (res && res.ok) done('ok');
        else done((res && res.message) || 'verify_failed');
      })
      .catch(function (err) {
        done(mapDomError(err));
      });
  }

  function assertPasskey(optionsUrl, postUrl, onError) {
    if (!window.PublicKeyCredential) {
      onError('Passkeys are not available in this browser. Use Chrome or Edge.');
      return;
    }
    fetch(optionsUrl, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (opts) {
        return navigator.credentials.get({ publicKey: publicKeyFromOptions(opts) });
      })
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
        onError((res && res.message) || 'verify_failed');
      })
      .catch(function (err) {
        onError(mapDomError(err) === 'cancelled'
          ? 'Passkey cancelled. You can try again or use an authenticator code.'
          : 'Passkey verification failed.');
      });
  }

  global.CMSMS_MFA = {
    registerPasskey: registerPasskey,
    assertPasskey: assertPasskey,
    credentialToJson: credentialToJson
  };
})(window);
