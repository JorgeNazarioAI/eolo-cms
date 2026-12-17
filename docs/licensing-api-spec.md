# Especificación de API — Servidor de Licencias Eolo Hosting (Fase F)

Este documento formaliza el contrato que `licensing.eolohosting.com` debe cumplir
para que el CMS ya construido (Fases C/D) funcione contra él sin cambios. **No
es código** — es la especificación extraída de dos fuentes que ya funcionan y
están probadas end-to-end en este repositorio:

- `app/Services/LicenseService.php` — el cliente (lo que el CMS envía y espera recibir).
- `tools/dev-license-server/server.php` — el stub de desarrollo que implementa
  este mismo contrato de forma mínima, sin ninguna de las garantías de
  producción (rate-limiting, persistencia real, panel de soporte, TLS).

Quien construya el servidor real puede tratar el stub como referencia de
comportamiento, pero **no debe reutilizarse tal cual en producción** — ver las
advertencias de su propio `README.md`.

---

## 1. Autenticación y transporte

- Todas las peticiones son `POST` con cuerpo `application/json`.
- **HTTPS obligatorio** en producción (el stub corre en HTTP porque es
  `localhost` de desarrollo — nunca aceptable fuera de ese contexto).
- No hay autenticación de API adicional a nivel de transporte (API key, mTLS)
  en esta versión del contrato — la única prueba de legitimidad end-to-end es
  la firma Ed25519 del payload devuelto. Si se añade autenticación de
  transporte más adelante, es aditiva (no rompe el contrato actual).

## 2. Criptografía

- Firma **Ed25519** (libsodium) sobre JSON canonicalizado: claves ordenadas
  alfabéticamente (`ksort`), `json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)`.
  Ver `bin/license-sign.php` (función `canonicalize()`) para la implementación
  de referencia — el servidor real debe producir bytes idénticos o la firma no
  verificará en el cliente.
- El servidor posee la clave **secreta** de licenciamiento. El CMS embebe solo
  la clave **pública** (`CMS_LICENSE_PUBLIC_KEY`, config del cliente).
- Esta clave es independiente de la de actualizaciones (`CMS_UPDATE_PUBLIC_KEY`)
  y de la de integridad (`CMS_INTEGRITY_PUBLIC_KEY`) — ver la nota de custodia
  de claves del plan de arquitectura (sección 7): un par de claves por
  propósito, nunca reutilizadas entre sí.

## 3. `POST /api/activate`

Emite una licencia firmada para un dominio, asociándola a una instalación.

### Request
```json
{
  "license_key": "EOLO-XXXX-YYYY-ZZZZ",
  "domain": "cliente-dominio.com",
  "installation_id": "inst_7c89b2c34a5d"
}
```
- `installation_id` lo genera el CMS una única vez (`LicenseService::installationId()`,
  guardado en `config/installation.json`) y es estable entre activaciones.

### Response `200 OK`
```json
{
  "payload": "<base64 del JSON canonicalizado, ver abajo>",
  "signature": "<base64, firma Ed25519 de esos mismos bytes>"
}
```

El `payload` decodificado (antes de base64) es este JSON, con las claves en
este orden alfabético exacto tras `ksort`:
```json
{
  "domain": "cliente-dominio.com",
  "expires_at": null,
  "installation_id": "inst_7c89b2c34a5d",
  "issued_at": "2026-07-09T02:52:41Z",
  "license_key": "EOLO-XXXX-YYYY-ZZZZ",
  "product_id": "eolo-web-cms-standard"
}
```
- `expires_at`: `null` para licencias perpetuas, o fecha ISO 8601 si el modelo
  comercial de Eolo Hosting introduce licencias con vencimiento — el cliente
  no valida hoy este campo (no implementado en `LicenseService`; es un punto
  abierto para cuando exista ese modelo de negocio).
- `domain`: el dominio que el CMS envió en el request. El servidor decide si
  emitir la licencia para ese dominio (p.ej. si ya hay una licencia activa
  para otro dominio con la misma `license_key`, el servidor puede rechazar o
  transferir — política de negocio, no la define este contrato).
- El cliente escribe esta respuesta en `config/license.key` tal cual:
  `{"payload": "...", "signature": "..."}`.

### Errores
Cualquier código HTTP ≠ 200, o un body sin `payload`+`signature`, o una firma
que no verifica contra `CMS_LICENSE_PUBLIC_KEY`, hace que
`LicenseController::activate()` muestre el mensaje de error al usuario sin
escribir `config/license.key`. Se recomienda `4xx` con `{"error": "mensaje"}`
para casos como clave inválida, ya usada en su límite de dominios, etc.

## 4. `POST /api/verify`

Chequeo periódico de vigencia. El CMS lo llama vía patrón *lazy-cron* (nunca
en cada request — ver `LicenseService::checkStatusInner()`), como máximo cada
`CMS_LICENSE_CHECK_INTERVAL_DAYS` (7 días por defecto), con timeout corto
(3s) — un servidor lento o caído **no debe** poder colgar el panel del
cliente, y el CMS ya lo tolera vía período de gracia (`CMS_LICENSE_GRACE_DAYS`,
14 días por defecto).

### Request
```json
{
  "license_key": "EOLO-XXXX-YYYY-ZZZZ",
  "installation_id": "inst_7c89b2c34a5d",
  "domain": "cliente-dominio.com"
}
```

### Response `200 OK`
```json
{ "status": "active" }
```
o
```json
{ "status": "revoked", "reason": "opcional, para logs internos de Eolo Hosting" }
```
- Cualquier valor de `status` distinto de `"active"` se trata como revocado.
- Si la respuesta no es 200, no tiene `status`, o la conexión falla/timeout,
  `LicenseService` interpreta esto como "servidor inalcanzable" — **no**
  como revocación — y aplica el período de gracia. Ver la sección 4 del plan
  ("Opción B descartada"): un servidor caído nunca debe equivaler a
  suspensión inmediata.

## 5. POST /api/update

Eolo Web CMS 2.6.0-RC1 consulta el catálogo desde una acción POST del panel, con rol `SUPER_ADMIN` y una licencia activa. El panel muestra el enlace y la evidencia verificable de la actualización. La aplicación del ZIP conserva el flujo de carga con SHA-256 y Ed25519, incluida la verificación de los bytes recibidos.

La versión del catálogo admite `x.y`, `x.y.z` y `x.y.z-RCn`. A efectos de comparación, `x.y` equivale a `x.y.0`, y cada RC precede a su versión final. Por ejemplo, `2.5 < 2.6.0-RC1 < 2.6.0-RC2 < 2.6`. Usa catálogos de pruebas para los candidatos. Los clientes que solo acepten formatos numéricos requieren la carga manual del ZIP firmado.

El cuerpo lleva `license_key`, `installation_id`, `current_version` y un `nonce` aleatorio hexadecimal. La respuesta es un sobre con `payload` y `signature` Base64. El JSON firmado tiene `purpose: update_catalogue`, instalación, versión solicitada, nonce y `available`. Si hay actualización incluye `version`, `download_url` HTTPS, `sha256` y `signature` del ZIP. La firma del sobre usa la clave de licencias. La firma del digest usa la clave de actualizaciones.

Los documentos de activación con `expires_at` omitido o nulo representan licencias perpetuas. Una fecha firmada RFC 3339 limita la vigencia al instante indicado. La renovación requiere un documento firmado nuevo. La gracia por desconexión se aplica dentro de la vigencia y respeta una suspensión registrada. Para rehabilitar una licencia vigente, el servicio confirma el estado activo.

El stub admite un catálogo de prueba en `data/update.json` con los cuatro campos de publicación. Una instancia de pruebas puede firmar el sobre con su clave de licencias y verificar un ZIP firmado con una clave de actualizaciones independiente.

## 6. Lo que este documento NO cubre (fuera de alcance de este repositorio)

Corresponde al equipo/proveedor que construya el servidor real, no al CMS:

- Rate-limiting y protección contra fuerza bruta de `license_key`.
- Panel interno de soporte (activar/revocar/transferir licencias a mano).
- Persistencia real (el stub usa un JSON plano, obviamente no apto para producción).
- Autenticación/autorización de quién puede llamar a estos endpoints más allá
  de conocer una `license_key` válida.
- Logging, alertado de anomalías (mismo dominio con múltiples licencias, etc.).
- Custodia de la clave secreta de firmado — ver sección 7 del plan de
  arquitectura de seguridad y licenciamiento.
- Panel de cliente para que el comprador vea el estado de su propia licencia.

Ver la nota "Estimación de 6 días optimista" en la sección 13 de
`mejorar-cms-hoy.md` para el desglose de por qué esto es varias semanas de
trabajo, no un fin de semana.
