<?php

namespace App\Exceptions;

use RuntimeException;

class VrIntegrityException extends RuntimeException
{
    public function __construct(string $message, public readonly array $facts = [], int $status = 422)
    {
        parent::__construct($message, $status);
    }

    public function render()
    {
        return response()->json([
            'success' => false, 'message' => $this->getMessage(),
            'data' => null, 'meta' => null, 'errors' => $this->facts,
        ], $this->getCode());
    }
}
