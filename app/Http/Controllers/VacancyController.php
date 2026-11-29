<?php

namespace App\Http\Controllers;

use App\Jobs\EvaluateVacancyWithAi;
use App\Jobs\RunDailySearch;
use App\Models\Source;
use App\Models\Vacancy;
use App\Services\Scoring\AlertDetector;
use App\Services\Scoring\VacancyScorer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VacancyController extends Controller
{
    public const DECISIONS = [
        'apply_now' => 'Postularse ya',
        'apply' => 'Postularse',
        'maybe' => 'Solo si hay pocas opciones',
        'skip' => 'No vale la pena',
        'pending' => 'Esperando la IA',
    ];

    public function index(Request $request): Response
    {
        $f = $request->validate([
            'tab' => 'nullable|in:activas,descartadas',
            'fuente' => 'nullable|string|max:40',
            'decision' => 'nullable|in:'.implode(',', array_keys(self::DECISIONS)),
            'modalidad' => 'nullable|in:remote,hybrid',
            'alerta' => 'nullable|in:'.implode(',', array_keys(AlertDetector::LABELS)),
            'salario_min' => 'nullable|integer|min:0',
            'dias' => 'nullable|integer|min:1|max:60',
            'q' => 'nullable|string|max:80',
        ]);
        $tab = $f['tab'] ?? 'activas';

        $query = ($tab === 'descartadas' ? Vacancy::discarded()->whereNull('duplicate_of_id') : Vacancy::active())
            ->with(['source', 'evaluation', 'links.source'])
            ->join('vacancy_evaluations as ev', fn ($j) => $j->on('ev.vacancy_id', '=', 'vacancies.id')->where('ev.is_current', true))
            ->select('vacancies.*');

        if ($g = $f['fuente'] ?? null) {
            $query->whereIn('vacancies.id', fn ($q) => $q->select('vacancy_id')->from('vacancy_links')
                ->whereIn('source_id', Source::where('group', $g)->orWhere('key', $g)->pluck('id')));
        }
        if ($d = $f['decision'] ?? null) {
            $d === 'pending' ? $query->where('ev.complete', false) : $query->where('ev.decision', $d);
        }
        if ($m = $f['modalidad'] ?? null) {
            $query->where('vacancies.work_mode', $m);
        }
        if ($a = $f['alerta'] ?? null) {
            $query->where('vacancies.alerts', 'like', '%"'.$a.'"%');
        }
        if ($min = $f['salario_min'] ?? null) {
            $query->where('vacancies.salary_cop_month', '>=', $min);
        }
        if ($days = $f['dias'] ?? null) {
            $query->where('vacancies.first_seen_at', '>=', now()->subDays($days));
        }
        if ($q = $f['q'] ?? null) {
            $query->where(fn ($w) => $w->where('vacancies.title', 'like', "%{$q}%")->orWhere('vacancies.company', 'like', "%{$q}%"));
        }

        // Mayor puntaje primero; a igual puntaje, mejor nota en D (desempate de la metodología) y más reciente.
        $page = $query->orderByDesc('ev.total')->orderByDesc('ev.grade_growth')->orderByDesc('vacancies.first_seen_at')
            ->paginate(20)->withQueryString()
            ->through(fn (Vacancy $v) => $this->card($v));

        return Inertia::render('vacancies/index', [
            'vacancies' => $page,
            'filters' => $f + ['tab' => $tab],
            'counts' => ['activas' => Vacancy::active()->count(), 'descartadas' => Vacancy::discarded()->whereNull('duplicate_of_id')->count()],
            'options' => [
                'sources' => Source::query()->get()->groupBy(fn ($s) => $s->group ?? $s->key)->map(fn ($g, $k) => ['value' => $k, 'label' => $this->groupLabel($k, $g)])->values(),
                'decisions' => collect(self::DECISIONS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
                'alerts' => collect(AlertDetector::LABELS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            ],
            'alertLabels' => AlertDetector::LABELS,
        ]);
    }

    public function show(Vacancy $vacancy): Response
    {
        $vacancy->load(['source', 'evaluation', 'links.source', 'original']);
        $e = $vacancy->evaluation;
        $w = config('busquemos.scoring.weights');

        return Inertia::render('vacancies/show', [
            'vacancy' => $this->card($vacancy) + [
                'description' => $vacancy->description,
                'partial' => $vacancy->partial,
                'discard_reason' => $vacancy->discard_reason,
                'passed_filters' => $vacancy->passed_filters,
                'country_restriction' => $vacancy->country_restriction ?? [],
                'job_type' => $vacancy->job_type,
                'duplicate_of' => $vacancy->original ? ['id' => $vacancy->original->id, 'title' => $vacancy->original->title] : null,
            ],
            'evaluation' => $e ? [
                'provider' => $e->provider,
                'model' => $e->model,
                'complete' => $e->complete,
                'salary_assumed' => $e->salary_assumed,
                'error' => $e->error,
                'updated_at' => $e->updated_at?->toIso8601String(),
                'criteria' => [
                    ['key' => 'A', 'label' => 'Salario', 'weight' => $w['A_salary'], 'points' => $e->points_a, 'grade' => null,
                        'evidence' => $vacancy->salary_cop_month ? 'Salario en COP: '.number_format($vacancy->salary_cop_month, 0, ',', '.').'/mes' : 'No publica salario: se puntúa con el mínimo.'],
                    ['key' => 'B', 'label' => 'Rol y tecnologías', 'weight' => $w['B_role'], 'points' => $e->points_b, 'grade' => $e->grade_role, 'evidence' => $e->evidence_role],
                    ['key' => 'C', 'label' => 'Nivel junior', 'weight' => $w['C_level'], 'points' => $e->points_c, 'grade' => $e->grade_level, 'evidence' => $e->evidence_level],
                    ['key' => 'D', 'label' => 'Experiencia y crecimiento', 'weight' => $w['D_growth'], 'points' => $e->points_d, 'grade' => $e->grade_growth, 'evidence' => $e->evidence_growth],
                    ['key' => 'E', 'label' => 'Beneficios', 'weight' => $w['E_benefits'], 'points' => $e->points_e, 'grade' => null,
                        'evidence' => ($e->benefits ?? $vacancy->benefits) ? implode(', ', array_map(fn ($b) => str_replace('_', ' ', $b), $e->benefits ?? $vacancy->benefits)) : 'Ninguno mencionado.'],
                    ['key' => 'F', 'label' => 'Modalidad', 'weight' => $w['F_work_mode'], 'points' => $e->points_f, 'grade' => null,
                        'evidence' => ['remote' => '100 % remoto', 'hybrid' => 'Híbrido en Bucaramanga'][$vacancy->work_mode] ?? 'Sin dato'],
                ],
                'requirements_met' => $e->requirements_met ?? [],
                'requirements_missing' => $e->requirements_missing ?? [],
            ] : null,
            'alertLabels' => AlertDetector::LABELS,
        ]);
    }

    /** Corregir B, C y D a mano: el puntaje se recalcula y la IA ya no la pisa. */
    public function updateGrades(Request $request, Vacancy $vacancy, VacancyScorer $scorer): RedirectResponse
    {
        $data = $request->validate([
            'role' => 'required|integer|between:0,4',
            'level' => 'required|integer|between:0,4',
            'growth' => 'required|integer|between:0,4',
            'note' => 'nullable|string|max:200',
        ]);

        $e = $scorer->applyManual($vacancy, ['role' => $data['role'], 'level' => $data['level'], 'growth' => $data['growth']], $data['note'] ?? null);

        return back()->with('success', 'Notas guardadas. Nuevo puntaje: '.number_format($e->total, 2, ',', '.'));
    }

    /** "Pegar descripción": completa una vacante que llegó con poca información y la vuelve a evaluar. */
    public function updateDescription(Request $request, Vacancy $vacancy, VacancyScorer $scorer): RedirectResponse
    {
        $data = $request->validate(['description' => 'required|string|min:80|max:20000']);
        $text = trim(strip_tags($data['description']));

        $vacancy->update([
            'description' => $text,
            'description_hash' => hash('sha256', $text),
            'partial' => false,
        ]);
        $scorer->rescore($vacancy->fresh());
        EvaluateVacancyWithAi::dispatch($vacancy->fresh(), true);

        return back()->with('success', 'Descripción guardada. La IA la está volviendo a evaluar.');
    }

    public function searchNow(): RedirectResponse
    {
        RunDailySearch::dispatch();

        return back()->with('success', 'Búsqueda en marcha. Las vacantes nuevas aparecerán en unos minutos.');
    }

    private function card(Vacancy $v): array
    {
        $e = $v->evaluation;

        return [
            'id' => $v->id,
            'title' => $v->title,
            'company' => $v->company,
            'source' => $v->source?->name,
            'url' => $v->url,
            'links' => $v->links->map(fn ($l) => ['source' => $l->source?->name, 'url' => $l->url])->values(),
            'work_mode' => $v->work_mode,
            'location' => $v->location,
            'salary_text' => $v->salary_text,
            'salary_cop_month' => $v->salary_cop_month,
            'published_at' => $v->published_at?->toDateString(),
            'first_seen_at' => $v->first_seen_at?->toIso8601String(),
            'score' => $e?->total,
            'max_possible' => $e?->max_possible,
            'complete' => (bool) $e?->complete,
            'decision' => $e?->decision,
            'decision_label' => $e?->decision ? self::DECISIONS[$e->decision] : null,
            'grades' => $e && $e->provider !== 'code' ? ['role' => $e->grade_role, 'level' => $e->grade_level, 'growth' => $e->grade_growth] : null,
            'alerts' => $v->alerts ?? [],
            'discard_reason' => $v->discard_reason,
        ];
    }

    private function groupLabel(string $group, $sources): string
    {
        return ['portales_remotos' => 'Portales remotos', 'correo' => 'Alertas por correo'][$group] ?? $sources->first()->name;
    }
}
