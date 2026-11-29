# Arquitectura

```text
php artisan jobs:import            (Scheduler: 7:00 a. m., hora Colombia · o el botón "Buscar ahora")
   │
   ├── GetOnBoardSource ─┐
   ├── RemotiveSource ───┤
   ├── HimalayasSource ──┼── JobSource::fetch() → VacancyData (formato común)
   └── EmailAlertsSource ┘   (IMAP solo lectura → parsers de LinkedIn, Computrabajo, elempleo, Torre, Get on Board)
                          │
                          ▼
                VacancyImporter
                  ├── VacancyScorer       → COP mensual, filtros F1/F2/P1, alertas, A–F con las notas vigentes
                  ├── Deduplicator        → URL normalizada, empresa|cargo|modalidad o similitud ≥ 90 %
                  └── guarda: vacancies, vacancy_links, vacancy_evaluations, agent_runs, email_messages

php artisan jobs:evaluate          (7:30 a. m.)
   └── EvaluateVacancyWithAi (cola) → AiProvider (ClaudeProvider | OpenAiProvider)
          └── salida JSON con esquema: notas B, C, D (0–4) + evidencia → VacancyScorer suma
```

| Carpeta | Qué hay |
|---|---|
| `app/Services/Sources` | Un conector por API. Todos implementan `JobSource`. |
| `app/Services/Email` | Lector IMAP y un parser por plataforma de alertas. |
| `app/Services/Ai` | Proveedores de IA, prompt y validación de la respuesta. |
| `app/Services/Scoring` | Filtros, conversión de moneda, lectura de salarios en texto, alertas y puntaje. |
| `app/Services/Dedup` | Agrupación de duplicados entre fuentes. |
| `app/Services/Import` | Registro de fuentes e importador. |
| `app/Http/Controllers/VacancyController.php` | Lista, detalle, corrección de notas, "Pegar descripción" y "Buscar ahora". |
| `resources/prompts` | Instrucciones de la IA. |
| `config/*.yaml` | Preferencias y metodología de puntaje. |
| `tests/Fixtures` | Respuestas de APIs y correos de ejemplo, **con datos ficticios**. |
