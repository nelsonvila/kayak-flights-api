# Kayak Flights API

API REST en Laravel 12 para consultar vuelos de Kayak mediante un proveedor de scraping, normalizar resultados y cachearlos en Redis durante una hora con soporte stale-if-error.

## Arquitectura

```mermaid
flowchart LR
  Client[Client] --> Request[FlightSearchRequest]
  Request --> Controller[FlightsController]
  Controller --> Service[FlightSearchService]
  Service --> Cache[FlightCacheRepository]
  Service --> Builder[KayakUrlBuilder]
  Service --> Provider[ScrapingProviderInterface]
  Provider --> Bee[ScrapingBeeProvider]
  Service --> Parser[KayakFlightParser]
  Parser --> DTO[Flight DTOs]
  Service --> Response[JSON + cache headers]
```

Controladores delgados delegan validacion, scraping, parsing y cache a clases dedicadas. El proveedor elegido es ScrapingBee porque expone una API simple, soporta timeouts/reintentos y evita llamar directamente a Kayak. La interfaz `ScrapingProviderInterface` permite sumar Bright Data sin cambiar `FlightSearchService`.

## Requisitos

- Docker Desktop con Docker Compose para la ejecucion recomendada.
- PHP 8.2.x, Composer 2 y Redis en `127.0.0.1:6379` solo si vas a ejecutar sin Docker.
- Una clave `SCRAPINGBEE_API_KEY` para llamadas reales.

## Inicio Rapido Con Docker

Esta es la forma recomendada para evaluar el proyecto porque levanta la API y Redis juntos.

```powershell
copy .env.docker.example .env
docker compose build
docker compose run --rm app php artisan key:generate
docker compose up
```

Edita `.env` antes de probar llamadas reales:

```dotenv
SCRAPINGBEE_API_KEY=tu_api_key_de_scrapingbee
```

Docker usa PHP 8.2, Redis interno y `phpredis`. El `compose.yaml` fuerza estas variables aunque tu `.env` venga de una ejecucion local:

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
SESSION_DRIVER=array
PHP_CLI_SERVER_WORKERS=1
```

Cuando los contenedores esten arriba, la API queda disponible en `http://127.0.0.1:8000`.

## Configurar ScrapingBee

El proxy elegido es ScrapingBee porque permite consultar Kayak sin llamar directo desde la API, tiene una API HTTP simple, soporta renderizado JavaScript, timeouts, reintentos y parametros utiles para paginas dinamicas.

Para obtener la API key:

1. Entra a `https://www.scrapingbee.com/`.
2. Crea una cuenta o inicia sesion.
3. Abre el dashboard de ScrapingBee.
4. Copia tu API key.
5. Pegala en `.env`:

```dotenv
SCRAPINGBEE_API_KEY=tu_api_key_de_scrapingbee
```

No subas tu `.env` al repositorio. El proyecto incluye `.env.example` y `.env.docker.example` para documentar las variables sin exponer secretos.

Variables utiles para Kayak:

```dotenv
SCRAPING_RENDER_JS=true
SCRAPING_WAIT_MS=5000
SCRAPING_WAIT_BROWSER=networkidle2
SCRAPING_WAIT_FOR=#flight-results-list-wrapper
SCRAPING_PREMIUM_PROXY=false
SCRAPING_COUNTRY_CODE=us
KAYAK_UCS_TOKEN=n8pldp
```

Si ScrapingBee devuelve timeouts, rate limits o HTML sin resultados parseables, la API responde con JSON de error. Si ya existe cache stale para esos mismos parametros, devuelve esa respuesta anterior con `X-Cache: STALE`.

## Instalacion Local En Windows/WSL

```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Configura `.env`:

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
SCRAPINGBEE_API_KEY=
SCRAPING_RENDER_JS=true
SCRAPING_WAIT_MS=0
SCRAPING_WAIT_BROWSER=
SCRAPING_PREMIUM_PROXY=false
SCRAPING_COUNTRY_CODE=
KAYAK_UCS_TOKEN=
```

`SCRAPING_WAIT_MS`, `SCRAPING_WAIT_BROWSER`, `SCRAPING_PREMIUM_PROXY`, `SCRAPING_COUNTRY_CODE` y `KAYAK_UCS_TOKEN` son opcionales. Sirven para pruebas reales cuando Kayak devuelve una pagina renderizada por JavaScript o una pantalla intermedia. Si ScrapingBee devuelve HTML sin resultados de vuelos, la API responde error y no inventa datos.

Inicia Redis en WSL:

```bash
sudo service redis-server start
redis-cli ping
```

Comprueba el puerto desde PowerShell:

```powershell
Test-NetConnection 127.0.0.1 -Port 6379
```

Cuando `TcpTestSucceeded` sea `True`, limpia caches de Laravel:

```powershell
php artisan optimize:clear
```

Levanta Laravel:

```powershell
php artisan serve
```

Si venias de levantar en Windows/WSL con Redis local, revisa que `.env` no quede con `REDIS_HOST=127.0.0.1` antes de usar Docker. Dentro de Docker el host correcto es el nombre del servicio: `redis`.

## Probar La API

### Curl

Healthcheck:

```powershell
curl "http://127.0.0.1:8000/health"
```

Buscar vuelos:

```powershell
curl -H "Accept: application/json" "http://127.0.0.1:8000/api/flights?origin=AGP&destination=MAD&departure_date=2026-12-12&return_date=2026-12-15"
```

Probar cache con la misma busqueda dos veces:

```powershell
curl -i -H "Accept: application/json" "http://127.0.0.1:8000/api/flights?origin=AGP&destination=MAD&departure_date=2026-12-12&return_date=2026-12-15"
```

```powershell
curl -i -H "Accept: application/json" "http://127.0.0.1:8000/api/flights?origin=AGP&destination=MAD&departure_date=2026-12-12&return_date=2026-12-15"
```

Usa fechas futuras para pruebas reales. Las fechas del PDF (`2026-01-12` y `2026-01-15`) ya quedaron en el pasado para una ejecucion hecha despues del 15 de enero de 2026, por lo que Kayak puede devolver una pagina sin resultados parseables.

La primera llamada deberia responder con `X-Cache: MISS`; la segunda, si usas exactamente los mismos parametros dentro de una hora, con `X-Cache: HIT`.

### Postman

Healthcheck:

```text
GET http://127.0.0.1:8000/health
```

Buscar vuelos:

```text
GET http://127.0.0.1:8000/api/flights?origin=AGP&destination=MAD&departure_date=2026-12-12&return_date=2026-12-15
```

Headers:

```text
Accept: application/json
```

Tambien puedes cargar los parametros desde la pestana `Params`:

| Key | Value |
| --- | --- |
| `origin` | `AGP` |
| `destination` | `MAD` |
| `departure_date` | `2026-12-12` |
| `return_date` | `2026-12-15` |

Para probar cache en Postman, envia dos veces la misma request de vuelos. En la pestana `Headers` de la respuesta, la primera deberia mostrar `X-Cache: MISS` y la segunda `X-Cache: HIT`.

### OpenAPI, Swagger Y Postman

La especificacion OpenAPI esta en `docs/openapi.yaml`. Sirve para documentar y probar la API sin armar las requests a mano.

Para usarla en Postman:

1. Abre Postman.
2. Ve a `Import`.
3. Selecciona `files`.
4. Importa `docs/openapi.yaml`.
5. Postman creara las requests `GET /api/flights` y `GET /health`.
6. Define la variable/base URL como `http://127.0.0.1:8000` si Postman no la detecta automaticamente.

Para verla en Swagger Editor:

1. Abre `https://editor.swagger.io/`.
2. Copia el contenido de `docs/openapi.yaml`.
3. Pegalo en el panel izquierdo.
4. Usa la documentacion generada para revisar parametros, headers y respuestas esperadas.

Respuesta exitosa:

```json
{
  "flights": [
    {
      "price": 71,
      "currency": "USD",
      "origin": {"code": "AGP", "city": "Malaga"},
      "destination": {"code": "MAD", "city": "Madrid"},
      "departure": "2026-12-12T05:00:00",
      "arrival": "2026-12-12T06:15:00",
      "durationInMinutes": 75,
      "stopCount": 0,
      "flightNumber": null,
      "marketingCarrier": {"code": "AE", "name": "Air Europa"},
      "operatingCarrier": {"code": "AE", "name": "Air Europa"}
    }
  ]
}
```

Errores:

```json
{
  "error": {
    "code": "SCRAPING_PROVIDER_ERROR",
    "message": "Unable to retrieve flight results.",
    "details": []
  }
}
```

## Cache

La clave publica usa `flights:{origin}:{destination}:{departure_date}:{return_date}`. Se guardan dos entradas internas: fresh (`FLIGHTS_CACHE_TTL=3600`) y stale (`FLIGHTS_STALE_CACHE_TTL=86400`). Headers:

- `X-Cache: MISS`: scraping realizado y cache actualizado.
- `X-Cache: HIT`: respuesta fresh desde Redis.
- `X-Cache: STALE`: scraping fallo y se devolvio la ultima respuesta stale.
- `X-Cache-Key`, `X-Scraped-At`, `Age`.

`Cache::lock()` evita cache stampede: una peticion scrapea y las demas esperan brevemente o usan stale si existe.

Decision de cache:

- `fresh`: dura 1 hora y cumple el requisito principal de no llamar a Kayak/ScrapingBee para requests repetidas.
- `stale`: dura 24 horas y se usa solo si el scrape nuevo falla, para priorizar disponibilidad.
- Redis fue elegido porque es simple de levantar con Docker, soporta TTL nativo y permite locks atomicos con `Cache::lock()`.

## Parser

`KayakFlightParser` busca primero JSON embebido y luego HTML visible con selectores centralizados. Convierte precios a enteros, duraciones a minutos, `Direct`/`Nonstop` a `stopCount=0`, elimina duplicados y usa `null` cuando un campo no es confiable. No inventa vuelos; los datos ficticios viven solo en fixtures de test.

Limitaciones conocidas: el HTML de Kayak puede cambiar, ScrapingBee puede aplicar rate limits, y Kayak puede devolver paginas bloqueadas o incompletas. En esos casos se responde con error uniforme o stale cache si existe.

## Calidad

```powershell
php artisan test
vendor\bin\pint --test
vendor\bin\phpstan analyse
composer validate --strict
composer check-platform-reqs
composer why-not php 8.2.0
php artisan route:list
```

La documentacion OpenAPI esta en `docs/openapi.yaml` y puede importarse en Postman o Swagger Editor.
