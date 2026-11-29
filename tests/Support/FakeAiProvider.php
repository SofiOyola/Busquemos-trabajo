<?php

namespace Tests\Support;

use App\Services\Ai\AiEvaluation;
use App\Services\Ai\AiProvider;

/** IA de mentiras para las pruebas: devuelve lo que se le indique y cuenta las llamadas. */
class FakeAiProvider implements AiProvider
{
    public int $calls = 0;

    /** @var list<string> */
    public array $texts = [];

    public function __construct(public array $response = []) {}

    public static function grades(int $role, int $level, int $growth, array $extra = []): self
    {
        return new self(array_merge(self::base(), [
            'grade_role' => $role, 'grade_level' => $level, 'grade_growth' => $growth,
        ], $extra));
    }

    public static function base(): array
    {
        return [
            'salary_text' => null, 'salary_min' => null, 'salary_max' => null, 'currency' => null,
            'salary_period' => null, 'work_mode' => null, 'location' => null, 'country_restriction' => [],
            'years_experience_required' => null, 'benefits' => [],
            'grade_role' => 4, 'evidence_role' => 'PHP y Laravel', 'grade_level' => 4, 'evidence_level' => '0 a 1 año',
            'grade_growth' => 3, 'evidence_growth' => 'mentoría', 'requirements_met' => ['PHP'], 'requirements_missing' => [],
        ];
    }

    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return 'fake-1';
    }

    public function evaluate(string $vacancyText): AiEvaluation
    {
        $this->calls++;
        $this->texts[] = $vacancyText;

        return AiEvaluation::fromArray($this->response, $this->name(), $this->model());
    }
}
