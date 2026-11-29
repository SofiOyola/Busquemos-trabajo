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
`BenefitDetector` busca frases como "seguro médico", "horario flexible" o "paid time off", y los *perks* de Get on Board. La IA también extrae beneficios; se usa la unión de ambos, y esto queda como respaldo cuando no hay IA.

### 9. La IA califica, el código suma
La IA solo devuelve notas 0–4 para B, C y D con la frase de la vacante que las justifica, en un JSON validado con esquema. Si el JSON no cumple, se descarta y la vacante sigue con el puntaje parcial. La IA solo completa salario, modalidad o país cuando la fuente no los traía, y nunca inventa: si no está en el texto, devuelve `null`.

### 10. Corrección manual gana
Si corrijo B, C o D a mano, la evaluación queda como `manual` y `jobs:evaluate` ya no la toca (salvo con `--force`).

### 11. Duplicados: la primera fuente es la original
La vacante que llega después apunta a la original (`duplicate_of_id`) y sus enlaces se suman a `vacancy_links`. Si la original no tenía descripción, toma la del duplicado.

### 12. Correo por IMAP con contraseña de aplicación
Ver [correo.md](correo.md). Solo se guarda el ID del correo, nunca el cuerpo.

### 13. Registro público cerrado
La app es personal: las cuentas se crean con `php artisan app:crear-usuaria`.
