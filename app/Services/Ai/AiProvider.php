<?php

namespace App\Services\Ai;

/**
 * IA intercambiable (plan, sección 4.6). Se elige con AI_PROVIDER en .env.
 * Solo recibe el texto de la vacante y el perfil público: nunca credenciales ni tokens.
 */
interface AiProvider
{
    public function name(): string;

    public function model(): string;

    /** @throws AiException */
    public function evaluate(string $vacancyText): AiEvaluation;
}
