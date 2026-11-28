# Fuentes y términos de uso

Reglas de cada fuente, con la fecha en que se revisaron. **Antes de activar o publicar una fuente, volver a revisar sus reglas y actualizar la fecha.**

Principio general: ninguna fuente inicia sesión en una plataforma, ni lee páginas con robots, ni evade CAPTCHA, MFA o límites de frecuencia. Si una API responde 429, la ejecución se detiene y se reintenta al día siguiente.

| Fuente | Cómo se consulta | Reglas | Cómo se cumplen en el código | Revisado |
|---|---|---|---|---|
| **Get on Board** | `GET /api/v0/search/jobs?query=…` (sin clave) | ≤ 20 consultas cada 5 s. Actualizar al menos cada 24 h y quitar las vacantes que ya no estén publicadas. Mostrar "Get on Board" y enlazar a `public_url`. No vender los datos ni usarlos para entrenar IA. Los agentes no pueden postular ni extraer perfiles. | 6 búsquedas × 2 páginas máximo, 300 ms entre consultas. Importación diaria. Las que no vuelven en la consulta se marcan `removed_at`. `url` = `public_url`. Solo se leen vacantes. | 28-nov-2026 |
| **Remotive** | `GET https://remotive.com/api/remote-jobs?category=software-dev` | Máximo 4 consultas al día; más de 2 por minuto bloquea. 24 h de retraso. Enlazar a la URL de Remotive y nombrarlo como fuente. No reenviar sus vacantes a otros portales (Jooble, Google Jobs, LinkedIn Jobs…). No mostrarlas para captar registros. | **1 consulta al día** (por categoría; la búsqueda por palabra clave se hace en local). `url` = URL de Remotive. App privada, no redistribuye. | 28-nov-2026 |
| **Himalayas** | `GET https://himalayas.app/jobs/api/search?q=…&seniority=Entry-level` | Datos refrescados cada 24 h. Enlace visible a himalayas.app y mencionar la fuente. Postular por `applicationLink`. | 4 búsquedas × 2 páginas, 500 ms entre consultas, una vez al día. `url` = `applicationLink`. | 28-nov-2026 |
| RemoteOK | `GET https://remoteok.com/api` | Enlazar a la vacante de RemoteOK y nombrarlo. No usar su logo. | Pendiente (fase 4). | — |
| We Work Remotely | RSS por categoría | Sus términos de API prohíben guardar datos y competir: solo título, empresa, fecha y link. | Pendiente (fase 4). | — |
| LinkedIn, Computrabajo, elempleo, Torre | **Solo alertas por correo** (semana 2) | Prohíben robots y extracción de datos. | No se consultan sus páginas. | — |

## Formatos observados (28-nov-2026)

- **Get on Board:** salario en `min_salary`/`max_salary` (USD mensuales), `remote_modality` ∈ `fully_remote`, `remote_local` (remoto solo en los países de `countries`), `hybrid`, `no_remote`. `seniority` 1 = sin experiencia, 2 = junior, 3 = semi senior, 4 = senior, 5 = expert. `modality` 1 = tiempo completo, 2 = medio tiempo, 3 = freelance, 4 = práctica.
- **Remotive:** salario en texto libre (`"$57K - $67K"`, `"$14/hour"`, `"$3.5k–$5k/month"`). Se lee con `SalaryTextParser`. Si dice "K" sin periodo se asume anual y se marca **"Revisar salario"**.
- **Himalayas:** `minSalary`/`maxSalary`, `currency`, `salaryPeriod` ∈ `annual`, `hourly`…; `locationRestrictions` = países donde hay que vivir. 20 resultados por página.
