# API de IA del CRM: referencia para el frontend

Endpoints del asistente "Pregúntale a tu CRM" y del análisis con IA de contactos (resumen, oportunidades y eventos sugeridos). Úsalos para generar las pantallas en Next.js.

## Convenciones generales

- **Base URL**: `{API_URL}/api`; en local, `http://php-api.test/api`.
- **Autenticación**: token Bearer de Sanctum en `Authorization: Bearer {token}`. Envía siempre `Accept: application/json`.
- **Idioma**: los textos generados (respuestas del asistente, análisis y mensajes de error) salen en el `language` del usuario autenticado (`es` o `en`). El frontend no envía el idioma.
- **Fechas**: ISO 8601 en UTC (`2026-11-03T18:16:41.000000Z`). Las fechas sin hora son `YYYY-MM-DD`.
- **Permisos**: `GET /me` devuelve `user.permissions`, una lista de slugs. Muestra u oculta cada función según la tabla siguiente. Los admins tienen todos los permisos.

| Slug | Habilita |
|---|---|
| `GET_ASSISTANT_CONVERSATIONS` | Ver la lista y el detalle de las conversaciones propias |
| `POST_ASSISTANT_CONVERSATION` | Preguntar al asistente |
| `DELETE_ASSISTANT_CONVERSATION_ID` | Borrar conversaciones propias |
| `DASHBOARD_VIEW` | Que el asistente responda preguntas de métricas (morosos, mejores clientes). Sin este permiso el asistente solo busca en notas, eventos y documentos |
| `GET_CONTACT_ID_AI` | Ver el último análisis con IA de un contacto |
| `POST_CONTACT_ID_AI` | Generar un análisis con IA |

### Errores comunes

Todos los errores responden JSON con `message`; los de validación incluyen además `errors`.

| Estado | Cuándo | Qué hacer en el frontend |
|---|---|---|
| `401` | Token ausente o expirado (1 h sin uso, 12 h con `remember_me`) | Volver al login |
| `403` | Falta el permiso de la ruta | Ocultar la acción |
| `404` | El registro no existe o el usuario no puede verlo (incluye conversaciones de otros usuarios) | Mensaje "no encontrado" |
| `422` | Validación: `{ "message": "...", "errors": { "campo": ["..."] } }` | Mostrar el error junto al campo |
| `429` | Más de 10 peticiones por minuto a un endpoint de IA (POST) | Pedir que espere un momento |
| `503` | El proveedor de IA falló o está saturado. `message` ya viene traducido | Mostrar `message` y ofrecer reintentar. No se guardó nada |

---

## 1. Autenticación

### `POST /login`
Body: `{ "login": "usuario o email", "password": "...", "remember_me": false }`

```json
{
  "token": "12|abc...",
  "token_type": "Bearer",
  "expires_in": 3600,
  "user": {
    "id": 1, "name": "Admin", "login": "admin", "role": "admin", "email": "...",
    "language": "es", "permissions": ["GET_ASSISTANT_CONVERSATIONS", "..."]
  }
}
```

### `GET /me`
Devuelve `{ "user": { ...igual que en login } }`.

### `POST /logout`
Revoca el token actual.

---

## 2. Asistente "Pregúntale a tu CRM"

Chat con historial. Cada pregunta:
1. Elige herramientas: búsqueda semántica en notas, eventos y PDFs, o métricas de ventas.
2. Las ejecuta con los permisos del usuario.
3. Responde con citas `[n]` que enlazan al registro original.

**UX importante**
- Una respuesta tarda **entre 10 y 30 segundos** (dos llamadas al modelo) y no hay streaming. Muestra un indicador de "pensando" y deshabilita el envío mientras tanto.
- Si el POST falla con `503`, la pregunta **no** queda guardada; permite reenviarla.
- `content` viene en **Markdown** (listas, negritas). Renderízalo como Markdown y convierte los marcadores `[n]` en enlaces o chips usando `citations`.

### Endpoints

| Método | Ruta | Permiso | Uso |
|---|---|---|---|
| `GET` | `/assistant/conversations` | `GET_ASSISTANT_CONVERSATIONS` | Lista paginada de conversaciones propias |
| `POST` | `/assistant/conversation` | `POST_ASSISTANT_CONVERSATION` | Crea una conversación con la primera pregunta |
| `GET` | `/assistant/conversation/{id}` | `GET_ASSISTANT_CONVERSATIONS` | Conversación con todos sus mensajes |
| `POST` | `/assistant/conversation/{id}/message` | `POST_ASSISTANT_CONVERSATION` | Pregunta de seguimiento en la conversación |
| `DELETE` | `/assistant/conversation/{id}` | `DELETE_ASSISTANT_CONVERSATION_ID` | Borra la conversación y sus mensajes |

### `POST /assistant/conversation`

| Campo | Tipo | Reglas |
|---|---|---|
| `question` | string | Requerido, máximo 2000 caracteres |
| `contact_id` | integer \| null | Opcional. Limita **toda** la conversación a ese contacto, útil para abrir el chat desde la ficha de un contacto. Si el contacto no es visible para el usuario responde `404` |

Responde `201` con el **mensaje del asistente** (objeto *Message*). Guarda `data.conversation_id` para las preguntas siguientes.

```json
{
  "data": {
    "id": 12,
    "conversation_id": 4,
    "role": "assistant",
    "content": "Acme ha planteado dos objeciones:\n\n* El precio es 15% más alto que su proveedor actual [1].\n* La implementación de seis semanas [2].",
    "citations": [
      {
        "ref": 1, "type": "event", "id": 88, "title": "Reunión de seguimiento",
        "contact": { "id": 31, "name": "Acme Corp" },
        "date": "2026-10-20", "page": null,
        "excerpt": "Notas: consideran que el precio es 15% mayor...",
        "contact_log_id": null, "file_url": null
      },
      {
        "ref": 2, "type": "attachment", "id": 5, "title": "Propuesta Acme.pdf",
        "contact": { "id": 31, "name": "Acme Corp" },
        "date": "2026-10-18", "page": 3,
        "excerpt": "La implementación toma seis semanas...",
        "contact_log_id": 140,
        "file_url": "http://php-api.test/storage/contacts/31/logs/140/2026-10-18_propuesta-acme.pdf"
      }
    ],
    "tools": ["search_records"],
    "provider": "gemini",
    "model": "gemini-3.5-flash-lite",
    "created_at": "2026-11-03T18:16:41.000000Z"
  }
}
```

### `POST /assistant/conversation/{id}/message`
Body: `{ "question": "¿Y en la última reunión?" }`. **No** acepta `contact_id`: si se envía responde `422`. El asistente usa los turnos anteriores para entender la pregunta de seguimiento. Responde `201` con el mensaje del asistente, igual que el endpoint anterior.

Responde `404` si la conversación es de otro usuario, o si se abrió desde un contacto que ya no es visible o fue eliminado.

### `GET /assistant/conversations`
Query: `page` (por defecto 1), `per_page` (por defecto 20, máximo 1000) y `filter[search]` (opcional, máximo 255 caracteres). Ordenadas de la más reciente a la más antigua por última actividad.

`filter[search]` devuelve las conversaciones con al menos una pregunta o respuesta que contenga el texto, sin distinguir mayúsculas ni acentos. Vacío equivale a no filtrar. Otra llave dentro de `filter` responde `422`.

```json
{
  "data": [
    {
      "id": 4,
      "title": "¿Qué objeciones ha puesto Acme?",
      "contact": { "id": 31, "name": "Acme Corp" },
      "created_at": "2026-11-03T18:10:00.000000Z",
      "updated_at": "2026-11-03T18:16:41.000000Z"
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1, "from": 1, "to": 1, "path": "...", "links": [] }
}
```
- `title` son los primeros 80 caracteres de la primera pregunta.
- `contact` es `null` si la conversación no se limitó a un contacto.

### `GET /assistant/conversation/{id}`
La misma conversación más `messages`, ordenados del más antiguo al más reciente, alternando `role: "user"` y `role: "assistant"`. Los mensajes del usuario tienen `citations: []`, `tools: []`, `provider: null` y `model: null`.

### `DELETE /assistant/conversation/{id}`
Responde `200` con `{ "message": "Eliminado." }`.

### Objeto *Message*

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | integer | |
| `conversation_id` | integer | |
| `role` | `"user"` \| `"assistant"` | |
| `content` | string | Markdown con marcadores `[n]`; solo quedan los marcadores que existen en `citations` |
| `citations` | *Citation*[] | Solo las fuentes citadas, ordenadas por `ref` |
| `tools` | string[] | Herramientas usadas: `search_records`, `top_customers`, `overdue_customers`. Vacío si no se usó ninguna |
| `provider`, `model` | string \| null | Proveedor y modelo de IA, informativos |
| `created_at` | string | ISO 8601 |

### Objeto *Citation*

| Campo | Tipo | Descripción |
|---|---|---|
| `ref` | integer | Número que aparece como `[ref]` en `content` |
| `type` | `"contact_log"` \| `"event"` \| `"attachment"` \| `"contact"` | Tipo de registro citado |
| `id` | integer | Id del registro: nota, evento, adjunto o contacto según `type` |
| `title` | string | Nombre de la nota o evento, nombre del archivo o nombre del contacto |
| `contact` | `{ id, name }` \| null | Contacto al que pertenece. `null` en eventos sin contacto |
| `date` | string \| null | `YYYY-MM-DD` de la nota, evento o adjunto. `null` en `contact` |
| `page` | integer \| null | Página del PDF, solo en `attachment` |
| `excerpt` | string \| null | Fragmento del texto citado (hasta unos 300 caracteres) para mostrar en un tooltip. `null` en `contact` |
| `contact_log_id` | integer \| null | Nota a la que pertenece el adjunto, solo en `attachment` |
| `file_url` | string \| null | URL pública del PDF, solo en `attachment` |

**A dónde enlaza cada tipo**

| `type` | Destino sugerido |
|---|---|
| `contact_log` | Ficha del contacto `contact.id`, con la nota `id` abierta o resaltada. Detalle: `GET /contact/{contact.id}/log/{id}` |
| `event` | Detalle del evento `id`. Detalle: `GET /event/{id}` |
| `attachment` | Abrir `file_url + "#page=" + page` en una pestaña nueva. Contexto: nota `contact_log_id` del contacto `contact.id` |
| `contact` | Ficha del contacto `id`. Aparece en las respuestas de métricas (morosos, mejores clientes) |

### Respuestas sin fuentes
Cuando no hay información, la respuesta llega como un mensaje normal (`201`) con `citations: []`. Su `content` es uno de estos textos, ya traducidos:
- No se encontró nada en los registros visibles para el usuario.
- La pregunta no es sobre el CRM, por ejemplo un saludo.
- El contacto mencionado no existe entre los visibles.

Muéstralos igual que cualquier respuesta.

### Ideas de pantallas
- **Chat global**: lista de conversaciones a la izquierda (`GET /assistant/conversations`) y el hilo a la derecha (`GET /assistant/conversation/{id}`). Botón "Nueva conversación" con `POST /assistant/conversation`.
- **Chat desde la ficha de un contacto**: el mismo componente, con el primer POST enviando `contact_id`. Muestra el contacto como etiqueta del chat.
- **Citas**: chips numerados al pie de cada respuesta, con tooltip `excerpt` e icono según `type`.

---

## 3. Análisis con IA de un contacto

Tres tipos de análisis sobre el historial de un contacto: notas, eventos, oportunidades y facturas. Se guarda el último generado por cada usuario, así que se puede mostrar sin volver a generarlo.

| `type` | Qué genera |
|---|---|
| `summary` | Resumen de la relación con el cliente |
| `opportunities` | Oportunidades de venta sugeridas |
| `events` | Próximas acciones sugeridas (llamadas, correos, reuniones), con borrador de correo cuando aplica |

### Endpoints

| Método | Ruta | Permiso | Uso |
|---|---|---|---|
| `GET` | `/contact/{contact}/ai/{type}` | `GET_CONTACT_ID_AI` | Último análisis de ese tipo generado **por el usuario actual**, o `{ "data": null }` |
| `POST` | `/contact/{contact}/ai/{type}` | `POST_CONTACT_ID_AI` | Genera uno nuevo (tarda 10–30 s), lo guarda y responde `201` |

- Un `type` desconocido responde `404`.
- Un contacto no visible responde `404`.
- Límite: 10 POST por minuto.

**Body del POST**: vacío, salvo en `type=events`, que acepta `{ "event_id": 123 }` opcional. Ese evento (por ejemplo, una llamada ya realizada) se usa como base para sugerir el seguimiento. Debe ser un evento del mismo contacto; si no, responde `422`. En otros tipos, `event_id` responde `422`.

### Respuesta (GET y POST)

```json
{
  "data": {
    "id": 7,
    "contact_id": 31,
    "event_id": null,
    "type": "summary",
    "content": { },
    "provider": "gemini",
    "model": "gemini-3.5-flash-lite",
    "created_by": { "id": 1, "name": "Admin", "login": "admin" },
    "created_at": "2026-11-03T18:16:41.000000Z"
  }
}
```

### `content` según `type`

**`summary`**
```json
{
  "summary": "Uno o dos párrafos.",
  "highlights": ["Hecho clave", "..."],
  "risks": ["Señal de alerta", "..."],
  "next_steps": ["Acción concreta", "..."]
}
```

**`opportunities`**
```json
{
  "suggestions": [
    {
      "title": "Renovación con soporte premium",
      "rationale": "Por qué se sugiere",
      "product_id": 12,
      "estimated_amount": 15000,
      "confidence": "medium"
    }
  ]
}
```
- `product_id` es `null` si no corresponde a un producto del catálogo. Para el nombre, usa `GET /products`.
- `estimated_amount` puede ser `null`.
- `confidence` vale `low`, `medium` o `high`.

**`events`**
```json
{
  "suggestions": [
    {
      "event_type_id": 3,
      "name": "Enviar propuesta revisada",
      "description": "Qué hacer",
      "direction": "outbound",
      "suggested_start_at": "2026-11-05T16:00:00+00:00",
      "rationale": "Por qué",
      "priority": "high",
      "draft": { "subject": "Propuesta revisada", "body": "Hola ..." }
    }
  ]
}
```
- Para el nombre e icono de `event_type_id`, usa `GET /event-types`.
- `direction` vale `inbound` o `outbound`.
- `priority` vale `low`, `medium` o `high`.
- `draft` es `null` cuando no aplica. Aplica en correos y mensajes de seguimiento, y `draft.subject` puede ser `null`.
- Las fechas siempre son futuras.

### Convertir una sugerencia en un registro
Las sugerencias solo se muestran; el usuario decide si las crea con los endpoints existentes.
- **Evento**: `POST /event` con `contact_id`, `name`, `event_type_id`, `direction`, `description` y `start_at` (= `suggested_start_at`). Además va `status_id` de un estatus de evento, normalmente `EV_PENDING`, que se obtiene de `GET /statuses/event`.
- **Oportunidad**: `POST /opportunity`. Ver la validación de `OpportunityStoreRequest` para los campos requeridos.
- **Borrador**: botón "Copiar" de `draft.subject` y `draft.body`. Todavía no hay envío de correo desde el CRM.

---

## 4. Lo que alimenta al asistente

El asistente busca en estos registros. Se indexan solos en segundo plano unos segundos después de guardarse, y respetan los permisos de cada uno.
- Notas de contacto: `POST /contact/{contact}/log` y `PUT /contact/{contact}/log/{log}`. Las notas privadas solo las encuentra su autor.
- Eventos: `POST /event` y `PUT /event/{event}`.
- PDFs adjuntos a notas: `POST /contact/{contact}/log/{log}/attachment` (form-data `file`). Solo PDF con texto; los escaneados no se indexan.

No hay que llamar a ningún endpoint para indexar.
