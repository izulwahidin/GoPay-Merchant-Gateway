<?php

declare(strict_types=1);

namespace GopayGateway\Http;

use RuntimeException;

/** An exception that carries an HTTP status and a public-safe message. */
final class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
    ) {
        parent::__construct($message, $status);
    }

    public static function badRequest(string $message): self
    {
        return new self(400, $message);
    }

    public static function unauthorized(string $message = 'Autentikasi gagal'): self
    {
        return new self(401, $message);
    }

    public static function notFound(string $message = 'Data tidak ditemukan'): self
    {
        return new self(404, $message);
    }

    public static function gone(string $message = 'Data sudah kedaluwarsa'): self
    {
        return new self(410, $message);
    }

    public static function tooManyRequests(string $message = 'Terlalu banyak permintaan. Coba lagi beberapa saat lagi.'): self
    {
        return new self(429, $message);
    }

    public static function serverError(string $message = 'Terjadi kesalahan pada server'): self
    {
        return new self(500, $message);
    }
}
