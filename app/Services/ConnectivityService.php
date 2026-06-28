<?php

namespace App\Services;

class ConnectivityService
{
    /**
     * Devuelve el proveedor a usar según esta prioridad:
     * 1. Si hay una selección manual en sesión, la respeta.
     * 2. Si está en modo automático, detecta internet.
     */
    public function resolveProvider(): string
    {
        $manual = session('provider_override');

        if (in_array($manual, ['anthropic', 'ollama'], true)) {
            return $manual;
        }

        return $this->hasInternet() ? 'anthropic' : 'ollama';
    }

    public function hasInternet(): bool
    {
        $host    = config('netconverter.connectivity_host', '8.8.8.8');
        $timeout = (int) config('netconverter.connectivity_timeout', 3);

        $socket = @fsockopen($host, 53, $errno, $errstr, $timeout);

        if ($socket) {
            fclose($socket);
            return true;
        }

        return false;
    }
}