# Decisiones técnicas

Registro corto de decisiones que no son obvias leyendo el código.

### 1. La tabla de vacantes se llama `vacancies`, no `jobs` (28-nov-2026)
Laravel ya usa `jobs` para la cola de tareas (`queue:work`). Para no mezclarlas, las vacantes viven en `vacancies`, `vacancy_links` y `vacancy_evaluations`. El comando sí se llama `jobs:import`, como en el plan.

### 2. El puntaje se configura en YAML (28-nov-2026)
`config/scoring.yaml` y `config/preferencias_busqueda.yaml` son el único lugar donde están los pesos, umbrales y preferencias. `config/busquemos.php` los carga. Si cambia la metodología, se cambia ahí.

### 3. El código suma; la IA solo califica B, C y D (plan, sección 4)
`ScoreCalculator` hace toda la aritmética. Mientras no haya notas de IA, la evaluación queda con `provider = code`, `complete = false`, sin decisión, y con `max_possible` para saber hasta dónde podría llegar.

### 4. Un rango salarial se compara por su mínimo
Si una vacante dice "900–1.200 USD", se usa 900 para F1 y para el criterio A, porque es lo único seguro.

### 5. Pago por hora: 160 h/mes en tiempo completo, 80 h en medio tiempo
Configurable en `scoring.yaml > salary.hours_per_month`.

### 6. Filtro de relevancia P1 (no es de la metodología)
Las vacantes cuyo título dice *senior, lead, staff, principal, manager…* se descartan con el motivo "P1" para no gastar IA en ellas. Siguen en la base de datos (pestaña "Descartadas"), así que si el filtro se equivoca se puede ver. Las palabras están en `preferencias_busqueda.yaml > relevance`.

### 7. "Remoto con restricción de país" es una alerta, no un filtro
Como dice el plan (4.4). Si pasa seguido, se puede convertir en un filtro F3.

### 8. Beneficios por palabras clave mientras llega la IA
`BenefitDetector` busca frases como "seguro médico", "horario flexible" o "paid time off", y los *perks* de Get on Board. En la semana 2 la IA hará esta extracción y esto queda como respaldo.
