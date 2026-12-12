<?php

function getEncryptionKey()
{
    return hash(
        'sha256',
        'SmartRoommateFinder-Encryption-Key-2026',
        true
    );
}

function encryptData($data)
{
    if ($data === null || $data === '') {
        return '';
    }

    $key = getEncryptionKey();

    $iv = random_bytes(12);

    $tag = '';

    $encrypted = openssl_encrypt(
        $data,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($encrypted === false) {
        return '';
    }

    return base64_encode(
        $iv . $tag . $encrypted
    );
}

function decryptData($encryptedData)
{
    if ($encryptedData === null || $encryptedData === '') {
        return '';
    }

    $key = getEncryptionKey();

    $data = base64_decode($encryptedData, true);

    if ($data === false || strlen($data) < 28) {
        return '';
    }

    $iv = substr($data, 0, 12);
    $tag = substr($data, 12, 16);
    $encrypted = substr($data, 28);

    $decrypted = openssl_decrypt(
        $encrypted,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return $decrypted === false ? '' : $decrypted;
}

?>