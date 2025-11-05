<?php

namespace SwooleWS\Exceptions;

/**
 * Excepción para errores de validación
 */
class ValidationException extends GameException
{
    private array $errors = [];
    
    public function __construct(string $message, array $errors = [], string $errorCode = 'VALIDATION_ERROR', int $code = 400)
    {
        parent::__construct($message, $errorCode, $code);
        $this->errors = $errors;
    }
    
    public function getErrors(): array
    {
        return $this->errors;
    }
    
    public function toArray(): array
    {
        $array = parent::toArray();
        if (!empty($this->errors)) {
            $array['errors'] = $this->errors;
        }
        return $array;
    }
}

