<?php

declare(strict_types=1);

namespace Ostaddehdari\EitaaClient\Transport;

use CurlHandle;
use Ostaddehdari\EitaaClient\Protocol\TlPacket;

final class CurlTransport implements BinaryTransport
{
    private const ENDPOINTS = [
        'api' => 'https://bagher.eitaa.ir/eitaa/',
        'upload' => 'https://ali.eitaa.com/eitaa/',
        'download' => 'https://hadi.eitaa.com/eitaa/',
    ];

    public function __construct(private readonly string $route = 'api', private readonly int $timeout = 30)
    {
        if (!isset(self::ENDPOINTS[$route])) {
            throw new \InvalidArgumentException('Unknown Eitaa transport route.');
        }
    }

    public function post(string $body): string
    {
        $handle = curl_init(self::ENDPOINTS[$this->route]);
        if ($handle === false) {
            throw new TransportException('Could not initialize cURL.');
        }

        $response = '';
        $tooLarge = false;
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type:', 'Accept: */*'],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $chunk) use (&$response, &$tooLarge): int {
                $size = strlen($chunk);
                if ($size > TlPacket::MAX_RESPONSE_BYTES - strlen($response)) {
                    $tooLarge = true;
                    return 0;
                }

                $response .= $chunk;
                return $size;
            },
        ];

        if (!curl_setopt_array($handle, $options)) {
            throw new TransportException('Could not configure cURL.');
        }

        if (curl_exec($handle) === false) {
            if ($tooLarge) {
                throw new TransportException('Eitaa response exceeds the size limit.');
            }

            $errno = curl_errno($handle);
            $message = $errno === CURLE_OPERATION_TIMEDOUT ? 'Eitaa connection timed out.' : 'Eitaa network request failed.';

            throw new TransportException($message, $errno);
        }

        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status >= 300) {
            throw new TransportException('Eitaa returned HTTP ' . $status . '.', $status);
        }

        return $response;
    }
}
