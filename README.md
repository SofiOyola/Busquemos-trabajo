# Busquemos trabajo

Agente personal de búsqueda de empleo. Cada día trae vacantes de **fuentes permitidas**, las normaliza, aplica mis filtros y les da un puntaje con mi propia metodología. Postular siempre lo hago yo.

> Proyecto de portafolio de [María Sofía Oyola Lozano](https://github.com/SofiOyola) · Laravel + React + SQL + APIs + tareas programadas.

![Dashboard con datos ficticios](docs/img/dashboard.png)

## Qué hace

- Consulta las APIs públicas de **Get on Board**, **Remotive** y **Himalayas**, respetando sus límites y reglas de atribución ([docs/fuentes_y_terminos.md](docs/fuentes_y_terminos.md)).
- Pasa todos los salarios a **COP mensuales** (USD, anual, mensual o por hora). Si un dato no aparece, queda como "no informado": nunca se inventa.
- Aplica los filtros eliminatorios **F1** (menos de 3.000.000 COP/mes) y **F2** (presencial, o híbrida fuera de Bucaramanga). Las descartadas se guardan con el motivo.
- Lee las **alertas por correo** de LinkedIn, Computrabajo, elempleo, Torre y Get on Board (IMAP, solo lectura) ([docs/correo.md](docs/correo.md)).
- El código calcula **A** salario, **E** beneficios y **F** modalidad. Una **IA intercambiable** (Claude u OpenAI) califica **B** rol, **C** nivel y **D** crecimiento de 0 a 4 con evidencia citada; las sumas siempre las hace el código. Si la IA se equivoca, se corrige a mano y no vuelve a pisarlo.
- **Agrupa duplicados**: la misma vacante que llega por dos fuentes se muestra una vez, con todos sus enlaces.
- Marca alertas: preguntar salario, remoto con restricción de país, pide mucha experiencia, publicación antigua, evaluación parcial.
- Dashboard con tarjetas por fuente, las 5 mejores y el botón **Buscar ahora**.
- Lista de vacantes con filtros (fuente, decisión, modalidad, alerta, salario, fecha) y pestaña de **descartadas** con el motivo.
- Detalle con el desglose A–F, requisitos que cumplo y que me faltan, todos los enlaces y el botón **Abrir y postularme** siempre a la vista.

![Lista de vacantes](docs/img/vacantes.png)
![Detalle de una vacante](docs/img/detalle.png)

## Cómo correrlo

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed

php artisan jobs:import                 # trae vacantes reales de las 3 APIs
php artisan jobs:import --source=remotive --dry-run   # prueba sin guardar
php artisan db:seed --class=DemoSeeder  # o datos ficticios para ver el dashboard

php artisan app:crear-usuaria tu@correo.com   # el registro público está cerrado
php artisan jobs:evaluate --sync        # califica B, C y D con la IA (requiere ANTHROPIC_API_KEY u OPENAI_API_KEY)

php artisan serve                       # http://localhost:8000
php artisan test                        # 103 pruebas
```

En producción basta con un cron que ejecute `php artisan schedule:run` cada minuto y un `php artisan queue:work`: la importación corre todos los días a las 7:00 a. m. (hora Colombia) y la evaluación con IA a las 7:30.

La IA solo recibe el texto de la vacante y el perfil profesional público ([perfil_profesional.md](perfil_profesional.md)); nunca credenciales ni datos personales. Cada texto se evalúa una sola vez por modelo, y `AI_MAX_PER_RUN` limita el gasto diario.

## Puntaje

La metodología completa está en [`config/scoring.yaml`](config/scoring.yaml). Pesos: salario 35, rol 20, nivel 15, crecimiento 15, beneficios 10, modalidad 5. La prueba de aceptación es el ejemplo resuelto de la metodología: la oferta A da **81,25**, la B **56,25** y la C queda descartada por F2 ([tests/Unit/ScoreCalculatorTest.php](tests/Unit/ScoreCalculatorTest.php)).

## Arquitectura

Ver [docs/arquitectura.md](docs/arquitectura.md) y [docs/decisiones_tecnicas.md](docs/decisiones_tecnicas.md).

| Capa | Tecnología |
|---|---|
| Backend y tareas | Laravel 12, Scheduler y Queues |
| Frontend | React + Inertia.js + Tailwind CSS 4 |
| Base de datos | SQLite en local; MySQL o PostgreSQL en producción |
| Pruebas | PHPUnit, con respuestas de las APIs simuladas (datos ficticios) |

## Límites

- **Nada de bots con mi cuenta.** No se inicia sesión en LinkedIn, Computrabajo, elempleo, Torre ni Get on Board, y no se leen sus páginas con robots. Esas plataformas entrarán por alertas de correo.
- No se evaden CAPTCHA, MFA ni límites de frecuencia. Si una API responde 429, se espera al día siguiente. Remotive se consulta como máximo cada 6 horas.
- La app es privada: no hay registro público y "Buscar ahora" admite 3 usos por hora.
- Abrir el link no cuenta como postulación: solo cuenta cuando yo la marco.

## Hoja de ruta

- ~~**Semana 1:** APIs, filtros, puntaje y dashboard.~~
- ~~**Semana 2:** alertas por correo, IA para B, C y D, deduplicación, lista y detalle de vacantes.~~
- **Semana 3:** mis postulaciones (estados, CV usado, notas), tasa USD→COP automática, despliegue con HTTPS.
