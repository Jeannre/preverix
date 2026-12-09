# Flujo de n8n · auditoría de vacíos (Documento 5, §5)

`flujo_auditoria.json` es el flujo exportado **sin credenciales**: los nodos 2, 4 y 5 usan credenciales de tipo *Header Auth* que cada instalación crea por su cuenta. El flujo solo audita y guarda; **no envía correos ni mensajes a nadie**.

| N.° | Nodo | Qué hace |
|---|---|---|
| 1 | Disparador manual | Inicia el flujo (para la demostración basta el disparo manual). |
| 2 | HTTP Request · `GET /api/auditoria.php` | Trae el JSON del auditor (código sin IA). |
| 3 | IF · ¿Hay vacíos? | `total_vacios > 0` → nodo 4; si no → nodo 5 con la frase «Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos». |
| 4 | HTTP Request a la API de Gemini | Redacta un resumen de cinco líneas. Recibe **solo** el JSON del auditor. |
| 5 | HTTP Request · `POST /api/informe.php` | Guarda el resumen con fecha en `informe_auditoria`. El endpoint rechaza textos de más de 1000 caracteres y lo guarda como dato. |

## Decisión de instalación

n8n se ejecuta **localmente** (misma máquina que XAMPP), así alcanza la aplicación sin ngrok:

```powershell
npx n8n
```

Abra `http://localhost:5678`. Si usa n8n en la nube, exponga la aplicación con `ngrok http 8077` durante la prueba y cambie la URL de los nodos 2 y 5 por la de ngrok (los endpoints exigen el token, porque con ngrok las peticiones llegan desde localhost).

## Pasos

1. Encienda la aplicación (MySQL de XAMPP y el servidor PHP en el puerto 8077):
   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8077 -t app
   ```
   Si la sirve con Apache, cambie en los nodos 2 y 5 `http://127.0.0.1:8077/api/…` por `http://localhost/preverix-jeanramosencalada/app/api/…`.
2. En `.env` ponga `N8N_TOKEN=` con un texto largo al azar (ya está en `.env.example`).
3. En n8n: **Workflows → Import from file** → `n8n/flujo_auditoria.json`.
4. Cree dos credenciales **Header Auth** (Credentials → Add credential → Header Auth):
   - `PREVERIX token`: Name `X-Preverix-Token`, Value = el `N8N_TOKEN` del `.env`.
   - `Gemini API key`: Name `x-goog-api-key`, Value = su `GEMINI_API_KEY`.
5. Asigne `PREVERIX token` a los nodos 2 y 5, y `Gemini API key` al nodo 4.
6. Pulse **Execute workflow**. Abra `app/auditoria.php#informes`: el informe aparece con su fecha.

## Antes del commit

Si vuelve a exportar el flujo, revise el archivo: no debe contener el token ni la clave. Solo puede aparecer el **nombre** de la credencial. Comprobación rápida:

```powershell
Select-String -Path n8n\flujo_auditoria.json -Pattern 'AIza|x-goog-api-key\":\s*\"[A-Za-z0-9]' 
```

No debe devolver nada.
