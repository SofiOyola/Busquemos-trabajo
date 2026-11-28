# Busquemos trabajo

Agente personal de búsqueda de empleo. Cada día trae vacantes de **fuentes permitidas**, las normaliza, aplica mis filtros y les da un puntaje con mi propia metodología. Postular siempre lo hago yo.

> Proyecto de portafolio de [María Sofía Oyola Lozano](https://github.com/SofiOyola) · Laravel + React + SQL + APIs + tareas programadas.

![Dashboard con datos ficticios](docs/img/dashboard.png)

## Qué hace (MVP, semana 1)

- Consulta las APIs públicas de **Get on Board**, **Remotive** y **Himalayas**, respetando sus límites y reglas de atribución ([docs/fuentes_y_terminos.md](docs/fuentes_y_terminos.md)).
- Pasa todos los salarios a **COP mensuales** (USD, anual, mensual o por hora). Si un dato no aparece, queda como "no informado": nunca se inventa.
- Aplica los filtros eliminatorios **F1** (menos de 3.000.000 COP/mes) y **F2** (presencial, o híbrida fuera de Bucaramanga). Las descartadas se guardan con el motivo.
- Calcula los criterios que hace el código: **A** salario, **E** beneficios y **F** modalidad. Los criterios **B**, **C** y **D** (rol, nivel y crecimiento) los calificará una IA con evidencia en la semana 2.
- Marca alertas: preguntar salario, remoto con restricción de país, pide mucha experiencia, publicación antigua, evaluación parcial.
- Dashboard con tarjetas por fuente y las 5 mejores vacantes, en computador y celular.

## Cómo correrlo

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed

php artisan jobs:import                 # trae vacantes reales de las 3 APIs
php artisan jobs:import --source=remotive --dry-run   # prueba sin guardar
php artisan db:seed --class=DemoSeeder  # o datos ficticios para ver el dashboard

php artisan serve                       # http://localhost:8000 (usuario de prueba: demo@example.test / password)
php artisan test                        # 68 pruebas
```

En producción basta con un cron que ejecute `php artisan schedule:run` cada minuto: la importación corre todos los días a las 7:00 a. m. (hora Colombia).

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
- No se evaden CAPTCHA, MFA ni límites de frecuencia. Si una API responde 429, se espera al día siguiente.
- Abrir el link no cuenta como postulación: solo cuenta cuando yo la marco.

## Hoja de ruta

- **Semana 2:** alertas por correo (Gmail), IA intercambiable (Claude u OpenAI) para B, C y D, deduplicación entre fuentes, lista y detalle de vacantes.
- **Semana 3:** mis postulaciones, "Pegar descripción", pestaña de descartadas, despliegue con HTTPS.
