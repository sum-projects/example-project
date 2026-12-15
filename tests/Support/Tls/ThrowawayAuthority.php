<?php declare(strict_types=1);

namespace App\Tests\Support\Tls;

use OpenSSLAsymmetricKey;
use OpenSSLCertificateSigningRequest;
use RuntimeException;

final readonly class ThrowawayAuthority
{
    private function __construct(private string $certificateFile)
    {
    }

    public static function create(): self
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('Cannot generate a key.');
        }

        $keyForRequest = $key;
        $request = openssl_csr_new(['commonName' => 'Throwaway authority of the tests'], $keyForRequest, ['digest_alg' => 'sha256']);
        if (!$request instanceof OpenSSLCertificateSigningRequest) {
            throw new RuntimeException('Cannot generate a certificate request.');
        }

        $certificate = openssl_csr_sign($request, null, $key, 1, ['digest_alg' => 'sha256']);
        if (false === $certificate) {
            throw new RuntimeException('Cannot sign the certificate.');
        }

        $pem = '';
        openssl_x509_export($certificate, $pem);
        $file = tempnam(sys_get_temp_dir(), 'throwaway-ca-');
        if (false === $file) {
            throw new RuntimeException('Cannot create a temporary file.');
        }
        file_put_contents($file, $pem);

        return new self($file);
    }

    public function certificateFile(): string
    {
        return $this->certificateFile;
    }

    public function __destruct()
    {
        @unlink($this->certificateFile);
    }
}
