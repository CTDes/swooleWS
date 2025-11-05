<?php

namespace SwooleWS\Exceptions;

/**
 * Excepción base del juego
 */
class GameException extends \Exception
{
    protected string $errorCode;
    
    public function __construct(string $message, string $errorCode = 'GAME_ERROR', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->errorCode = $errorCode;
    }
    
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
    
    public function toArray(): array
    {
        return [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ];
    }
}

