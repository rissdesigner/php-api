# AGENTS.md

## Proyecto

Backend API REST en Laravel 12 (PHP 8.2) para una aplicación Next.js.

Las rutas API responden JSON. No usar Blade ni vistas web para responder al API. Excepciones: plantillas Blade en `resources/views/pdf/` para generar documentos (cotizaciones, facturas), que se entregan como PDF y nunca como HTML, y plantillas en `resources/views/emails/` para el cuerpo de los correos que envía el sistema.

## Reglas

- Seguir las convenciones de Laravel y los patrones existentes del proyecto.
- Mantener los controladores simples; usar Services para la lógica de negocio cuando sea necesario. No crear un Service por cada método trivial.
- Usar Form Requests para validaciones.
- Usar API Resources para las respuestas de la API.
- Usar relaciones y funcionalidades de Eloquent en lugar de SQL directo cuando sea posible.
- Usar migrations para cualquier cambio en la estructura de la base de datos.
- Mantener las rutas de la API en `routes/api.php` y registrar ese archivo en `bootstrap/app.php`.
- Autenticar el API con Laravel Sanctum. No mezclar autenticación por sesión web en las rutas API.
- Preferir funciones de no más de 50 líneas. Puede haber excepciones en funciones muy complejas.
- Comentarios solo cuando aporten contexto (el porqué, una decisión o un detalle no obvio). No comentar lo que el código ya dice.
- Escribir código simple y directo. Evitar abstracciones preventivas.
- No modificar `.env` ni incluir secretos en el código.
- No agregar dependencias nuevas sin necesidad. Sanctum sí está previsto para este proyecto, y `barryvdh/laravel-dompdf` para generar los PDF.
- Mantener los cambios enfocados en la tarea solicitada y evitar refactorizaciones no relacionadas.
- Configurar CORS y `APP_URL` para el frontend Next.js. No hardcodear orígenes en el código.
- Localizar solo mensajes y textos generados por la API según `users.language` del usuario autenticado. Sin autenticación, inglés. No traducir contenido de la base de datos. Usar `__('English text')` con traducciones en `lang/es.json` (clave = inglés). Añadir el español en ese archivo al introducir un texto nuevo. Excepción: los documentos para el cliente (PDF de cotización o factura) usan `contacts.language` del cliente y, si no tiene, el del usuario autenticado.

## Validación

Antes de finalizar:

- Ejecutar las pruebas relevantes (`php artisan test` o el archivo tocado).
- Ejecutar Pint (`vendor/bin/pint --dirty`).
- Revisar el git diff y eliminar cambios no relacionados.
