<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Traits;

use OpenSSLAsymmetricKey;
use OpenSSLCertificateSigningRequest;

use function openssl_csr_new;
use function openssl_csr_sign;
use function openssl_pkey_new;
use function openssl_x509_export;

use const OPENSSL_KEYTYPE_RSA;

trait SamlTestsTrait
{
    public static function malformedQueries(): array
    {
        return array(
            'no message' => array('sls'),
            'sls with a value and no message' => array('sls=1'),
            'both messages' => array('sls&SAMLRequest=abc&SAMLResponse=def'),
            'empty request' => array('sls&SAMLRequest='),
            'empty response' => array('sls&SAMLResponse'),
            'empty response with equals' => array('sls&SAMLResponse='),
            'array request' => array('sls&SAMLRequest[]=abc'),
            'array response' => array('sls&SAMLResponse[a]=abc'),
            'lowercase name' => array('sls&samlrequest=abc'),
        );
    }

    /** @return array{OpenSSLAsymmetricKey, string} */
    protected static function idpCredentials(): array
    {
        $key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
        self::assertNotFalse($key);
        $csr = openssl_csr_new(array('commonName' => 'idp.example.test'), $key, array('digest_alg' => 'sha256'));
        self::assertInstanceOf(OpenSSLCertificateSigningRequest::class, $csr);
        $certificate = openssl_csr_sign($csr, null, $key, 1, array('digest_alg' => 'sha256'));
        self::assertNotFalse($certificate);
        self::assertTrue(openssl_x509_export($certificate, $cert));
        return array($key, $cert);
    }
}
