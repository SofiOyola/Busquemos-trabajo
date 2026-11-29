# Arquitectura

```text
php artisan jobs:import            (Scheduler: todos los días 7:00 a. m., hora Colombia)
   │
   ├── GetOnBoardSource ─┐
   ├── RemotiveSource ───┼── JobSource::fetch() → VacancyData (formato común)
   └── HimalayasSource ──┘
                          │
                          ▼
                VacancyImporter
                  ├── CurrencyConverter   → salario en COP mensual
                  ├── Filters             → F1 (salario) y F2 (modalidad) + P1 (relevancia)
                  ├── AlertDetector       → preguntar salario, restricción de país, etc.
                  ├── ScoreCalculator     → A, E y F (B, C y D: IA, semana 2)
                  └── guarda: vacancies, vacancy_links, vacancy_evaluations, agent_runs
```

| Carpeta | Qué hay |
|---|---|
| `app/Services/Sources` | Un conector por fuente. Todos implementan `JobSource`. |
| `app/Services/Scoring` | Filtros, conversión de moneda, lectura de salarios en texto, alertas y puntaje. |
| `app/Services/Import` | Registro de fuentes e importador. |
| `app/Data/VacancyData.php` | Formato común de una vacante (plan, sección 6.1). |
| `config/*.yaml` | Preferencias y metodología de puntaje. |
| `tests/Fixtures/sources` | Respuestas de ejemplo de cada API, **con datos ficticios**. |
