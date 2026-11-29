<?php

namespace App\Services\Ai;

/**
 * Arma el prompt. La parte fija (instrucciones + perfil) va primero para aprovechar
 * el caché de prompts; el texto de la vacante va al final.
 */
class PromptBuilder
{
    public function system(): string
    {
        $instructions = file_get_contents(resource_path('prompts/evaluar_vacante.md'));
        $profile = file_get_contents(base_path('perfil_profesional.md'));

        return $instructions."\n\n<perfil_de_la_candidata>\n".trim($profile)."\n</perfil_de_la_candidata>";
    }

    public function user(string $vacancyText): string
    {
        return "<vacante>\n".trim($vacancyText)."\n</vacante>";
    }
}
