# Alertas de empleo por correo

LinkedIn, Computrabajo, elempleo, Torre y Get on Board entran a la app **solo por los correos de alerta** que ellas mismas envían. Nunca se inicia sesión en esas plataformas.

## Configuración (una vez)

1. Crea un Gmail dedicado a la búsqueda (o usa el tuyo) y activa la **verificación en 2 pasos**.
2. En *Cuenta de Google → Seguridad → Contraseñas de aplicaciones*, crea una contraseña para "Busquemos trabajo".
3. En Gmail, crea la etiqueta `alertas-empleo` y un filtro que mueva ahí los correos de alertas (remitentes de LinkedIn Jobs, Computrabajo, elempleo, Torre y Get on Board).
4. En cada plataforma, activa las alertas diarias con tus búsquedas.
5. En `.env`:

```dotenv
IMAP_USERNAME=tu-correo@gmail.com
IMAP_PASSWORD=la-contraseña-de-aplicación
IMAP_FOLDER=alertas-empleo
```

Con `IMAP_USERNAME` lleno, la fuente `email` se suma sola a `jobs:import`. Para probar solo esta fuente: `php artisan jobs:import --source=email --dry-run`.

## Qué se guarda

- Del correo solo se guarda su **ID**, remitente, fecha y cuántas vacantes se encontraron (tabla `email_messages`). El cuerpo del correo no se guarda.
- La lectura es de solo lectura: no marca como leído, no mueve ni borra correos.
- Cada vacante queda marcada como **parcial**, porque las alertas traen poco texto. En el detalle aparece "Pegar descripción" para completarla y volver a evaluarla.
- Si un correo no se pudo leer, queda con estado `revisar`.

## Por qué IMAP y no la API de Gmail

La API de Gmail en modo de prueba obliga a reconectar cada 7 días. IMAP con contraseña de aplicación funciona sin ese paso y se puede revocar en cualquier momento desde la cuenta de Google.
