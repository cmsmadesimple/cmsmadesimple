<?php
#CMS - CMS Made Simple
#(c) 2026 by the CMS Made Simple Development Team / contributors
#Visit our homepage at: https://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.

namespace CMSMS\Mfa;

/**
 * Minimal CBOR decoder for WebAuthn attestation / COSE keys.
 *
 * @since 2.2.24
 */
final class Cbor
{
    /** @var string */
    private $buf;
    /** @var int */
    private $offset = 0;

    private function __construct(string $buf)
    {
        $this->buf = $buf;
    }

    /**
     * @return mixed
     */
    public static function decode(string $bin)
    {
        $self = new self($bin);
        $val = $self->parse();
        return $val;
    }

    /**
     * @return mixed
     */
    private function parse()
    {
        if ($this->offset >= strlen($this->buf)) {
            throw new \RuntimeException('CBOR underflow');
        }
        $ib = ord($this->buf[$this->offset++]);
        $major = $ib >> 5;
        $ai = $ib & 0x1f;
        $val = $this->read_ai($ai);

        switch ($major) {
            case 0:
                return $val;
            case 1:
                return -1 - $val;
            case 2:
                return $this->read($val);
            case 3:
                return $this->read($val);
            case 4:
                $arr = [];
                for ($i = 0; $i < $val; $i++) {
                    $arr[] = $this->parse();
                }
                return $arr;
            case 5:
                $map = [];
                for ($i = 0; $i < $val; $i++) {
                    $k = $this->parse();
                    $map[$k] = $this->parse();
                }
                return $map;
            case 6:
                return $this->parse(); // tag: ignore, return content
            case 7:
                if ($ai === 20) {
                    return false;
                }
                if ($ai === 21) {
                    return true;
                }
                if ($ai === 22 || $ai === 23) {
                    return null;
                }
                throw new \RuntimeException('Unsupported CBOR simple');
            default:
                throw new \RuntimeException('Unsupported CBOR major type');
        }
    }

    private function read_ai(int $ai): int
    {
        if ($ai < 24) {
            return $ai;
        }
        if ($ai === 24) {
            return ord($this->read(1));
        }
        if ($ai === 25) {
            return unpack('n', $this->read(2))[1];
        }
        if ($ai === 26) {
            return unpack('N', $this->read(4))[1];
        }
        if ($ai === 27) {
            $parts = unpack('N2', $this->read(8));
            return $parts[1] << 32 | $parts[2];
        }
        throw new \RuntimeException('Unsupported CBOR additional info');
    }

    private function read(int $n): string
    {
        if ($n < 0 || ($this->offset + $n) > strlen($this->buf)) {
            throw new \RuntimeException('CBOR underflow');
        }
        $out = substr($this->buf, $this->offset, $n);
        $this->offset += $n;
        return $out;
    }
}
