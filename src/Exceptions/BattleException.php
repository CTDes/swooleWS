<?php

namespace SwooleWS\Exceptions;

/**
 * Excepción para errores de batalla
 */
class BattleException extends GameException
{
    public function __construct(string $message, string $errorCode = 'BATTLE_ERROR', int $code = 400)
    {
        parent::__construct($message, $errorCode, $code);
    }
}

