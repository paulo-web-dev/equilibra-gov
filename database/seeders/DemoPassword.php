<?php

namespace Database\Seeders;

use RuntimeException;

/**
 * Password of the demo users (config equilibra.demo.password). Outside
 * "local" and "testing", the default "password" (or a short one) is refused:
 * set EQUILIBRA_DEMO_PASSWORD on the server.
 */
final class DemoPassword
{
    public static function value(): string
    {
        $password = (string) config('equilibra.demo.password');

        if (! app()->environment(['local', 'testing']) && ($password === 'password' || mb_strlen($password) < 12)) {
            throw new RuntimeException('Defina EQUILIBRA_DEMO_PASSWORD no .env (12 caracteres ou mais, diferente de "password") antes de rodar os seeders de demonstração fora do ambiente local.');
        }

        return $password;
    }
}
