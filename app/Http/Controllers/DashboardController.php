<?php

namespace App\Http\Controllers;

use App\Models\AgentRun;
use App\Models\Source;
use App\Models\Vacancy;
use App\Services\Scoring\AlertDetector;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Tarjetas del boceto (plan, sección 7.1). Las de correo llegan en la semana 2. */
    private const CARDS = [
        'getonbrd' => ['label' => 'Get on Board', 'via' => 'API'],
        'portales_remotos' => ['label' => 'Portales remotos', 'via' => 'Remotive · Himalayas'],
        'linkedin' => ['label' => 'LinkedIn', 'via' => 'Alertas por correo'],
        'computrabajo' => ['label' => 'Computrabajo', 'via' => 'Alertas por correo'],
        'elempleo' => ['label' => 'elempleo', 'via' => 'Alertas por correo'],
        'torre' => ['label' => 'Torre', 'via' => 'Alertas por correo'],
    ];

    public function __invoke(): Response
    {
        $today = Carbon::today();
        $sources = Source::all()->keyBy('key');

        $cards = collect(self::CARDS)->map(function ($card, $group) use ($sources, $today) {
            $ids = $sources->filter(fn ($s) => ($s->group ?? $s->key) === $group)->pluck('id');
            $base = Vacancy::active()->whereIn('source_id', $ids);

            return [
                'key' => $group,
                'label' => $card['label'],
                'via' => $card['via'],
                'connected' => $ids->isNotEmpty(),
                'new_today' => (clone $base)->where('first_seen_at', '>=', $today)->count(),
                'active' => (clone $base)->count(),
                'top' => $this->top((clone $base), 3),
            ];
        })->values();

        $lastRun = AgentRun::latest('started_at')->first();

        return Inertia::render('dashboard', [
            'cards' => $cards,
            'top' => $this->top(Vacancy::active(), 5),
            'agent' => [
                'last_run_at' => $lastRun?->started_at?->toIso8601String(),
                'status' => $lastRun ? ($lastRun->status === 'running' ? 'running' : ($sources->contains(fn ($s) => $s->last_error) ? 'error' : 'ok')) : 'never',
                'errors' => $sources->filter(fn ($s) => $s->last_error)->map(fn ($s) => ['source' => $s->name, 'error' => $s->last_error])->values(),
            ],
            'totals' => [
                'active' => Vacancy::active()->count(),
                'new_today' => Vacancy::active()->where('first_seen_at', '>=', $today)->count(),
                'discarded' => Vacancy::discarded()->count(),
            ],
            'alertLabels' => AlertDetector::LABELS,
        ]);
    }

    private function top($query, int $n): array
    {
        return $query->with(['evaluation', 'source'])
            ->join('vacancy_evaluations as ev', fn ($j) => $j->on('ev.vacancy_id', '=', 'vacancies.id')->where('ev.is_current', true))
            ->orderByDesc('ev.total')
            ->orderByDesc('vacancies.published_at')
            ->select('vacancies.*')
            ->limit($n)
            ->get()
            ->map(fn (Vacancy $v) => [
                'id' => $v->id,
                'title' => $v->title,
                'company' => $v->company,
                'source' => $v->source->name,
                'url' => $v->url,
                'work_mode' => $v->work_mode,
                'location' => $v->location,
                'salary_text' => $v->salary_text,
                'salary_cop_month' => $v->salary_cop_month,
                'published_at' => $v->published_at?->toDateString(),
                'score' => $v->evaluation?->total,
                'max_possible' => $v->evaluation?->max_possible,
                'complete' => (bool) $v->evaluation?->complete,
                'alerts' => $v->alerts ?? [],
            ])->all();
    }
}
