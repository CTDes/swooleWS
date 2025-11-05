<?php

namespace SwooleWS\Exceptions;

/**
 * Excepción para errores de autenticación
 */
class AuthenticationException extends GameException
{
    public function __construct(string $message = 'Authentication failed', string $errorCode = 'AUTHENTICATION_ERROR', int $code = 401)
    {
        parent::__construct($message, $errorCode, $code);
    }
}

