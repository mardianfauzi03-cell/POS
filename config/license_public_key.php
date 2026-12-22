<?php
/**
 * Public Key (ECDSA P-256) untuk memverifikasi Signed License File (.poslic).
 * Private signing key TIDAK PERNAH disimpan di aplikasi pelanggan.
 */

if (!defined('POS_LICENSE_PUBLIC_KEY')) {
    define('POS_LICENSE_PUBLIC_KEY', <<<'PEM'
-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAETSkLNdU5TJyNJvY6idkgPWcxf+EU
SKfwoZ7Ffwtw2tr+J43aTMrbE79TSbQgjI+g+BmsqijnnZA33MCeMXmHMg==
-----END PUBLIC KEY-----
PEM
    );
}
