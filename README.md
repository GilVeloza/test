# Mews Hotel API – Laravel Backend Challenge

A **Laravel-based REST API** secured with token authentication (Laravel Sanctum), integrating with the **Mews Connector API** to retrieve hotel room availability, pricing, and reservations. Includes a **Dialogflow-powered chatbot** (bonus) for natural language availability queries.

---

## Table of Contents

- [Architecture Overview](#architecture-overview)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [Getting Started](#getting-started)
- [Authentication](#authentication)
- [API Endpoints](#api-endpoints)
  - [Auth Endpoints](#auth-endpoints)
  - [Availability Endpoint](#availability-endpoint)
  - [Reservations Endpoint](#reservations-endpoint)
  - [Chatbot Endpoint (Bonus)](#chatbot-endpoint-bonus)
- [Error Handling](#error-handling)
- [Rate Limiting](#rate-limiting)
- [Testing](#testing)
- [Dialogflow Setup (Bonus)](#dialogflow-setup-bonus)
- [Design Decisions & Assumptions](#design-decisions--assumptions)

---

## Architecture Overview

```
┌─────────────────────────────────────────────────────────────┐
│                        Client                                │
│              (Postman / Frontend / Chatbot)                   │
└──────────────────────┬──────────────────────────────────────┘
                       │  Authorization: Bearer <token>
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                    Laravel API                               │
│  ┌──────────┐  ┌─────────────────┐  ┌───────────────────┐   │
│  │  Auth     │  │  Rate Limiting  │  │  Validation       │   │
│  │ (Sanctum) │  │  (100 req/hr)   │  │  (FormRequest)    │   │
│  └──────────┘  └─────────────────┘  └───────────────────┘   │
│                                                              │
│  ┌────────────────────┐  ┌──────────────────────────────┐   │
│  │  Controllers        │  │  Services (Business Logic)   │   │
│  │  ├─ Availability    │  │  ├─ MewsApiClient            │   │
│  │  ├─ Reservations    │  │  ├─ MewsAvailabilityService  │   │
│  │  ├─ Chatbot         │  │  ├─ MewsReservationService   │   │
│  │  └─ Auth            │  │  ├─ DialogflowService        │   │
│  └────────────────────┘  │  └─ ChatbotResponseFormatter  │   │
│                           └──────────────────────────────┘   │
└──────────────────────┬──────────────────────────────────────┘
                       │
          ┌────────────┴────────────┐
          ▼                         ▼
┌─────────────────┐      ┌─────────────────────┐
│  Mews Connector │      │  Dialogflow         │
│  API (Demo)     │      │  (Optional/Bonus)   │
│  mews-demo.com  │      │  detectIntent       │
└─────────────────┘      └─────────────────────┘
```

### Request Flow

1. **Client** sends an authenticated request to the Laravel API
2. **Middleware** validates the Bearer token (Sanctum) and rate limits
3. **FormRequest** validates input parameters (422 on failure)
4. **Controller** delegates to the appropriate service
5. **Service** calls the Mews Connector API and processes the response
6. **Response** is returned in the specified JSON format

---

## Tech Stack

| Component       | Technology                |
|-----------------|---------------------------|
| Framework       | Laravel 12.x              |
| PHP Version     | 8.2+                      |
| Authentication  | Laravel Sanctum           |
| HTTP Client     | Laravel HTTP (Guzzle)     |
| Database        | SQLite (for tokens/users) |
| Testing         | PHPUnit + Mockery         |
| External API    | Mews Connector API        |
| Chatbot (Bonus) | Dialogflow ES / Fallback  |

---

## Project Structure

```
app/
├── Exceptions/
│   └── MewsApiException.php          # Custom exception for Mews API errors
├── Http/
│   ├── Controllers/Api/
│   │   ├── AuthController.php         # Register, Login, Logout
│   │   ├── AvailabilityController.php # GET /api/mews/availability
│   │   ├── ChatbotController.php      # POST /api/chatbot/message
│   │   └── ReservationsController.php # GET /api/mews/reservations
│   └── Requests/
│       ├── AvailabilityRequest.php     # Validation rules for availability
│       ├── ChatbotRequest.php          # Validation rules for chatbot
│       └── ReservationsRequest.php     # Validation rules for reservations
├── Models/
│   └── User.php                       # User model (HasApiTokens)
├── Providers/
│   └── AppServiceProvider.php         # Service bindings + rate limiters
└── Services/
    ├── MewsApiClient.php              # Low-level Mews API HTTP client
    ├── MewsAvailabilityService.php    # Availability business logic
    ├── MewsReservationService.php     # Reservations business logic
    ├── DialogflowService.php          # Dialogflow detectIntent + fallback NLP
    └── ChatbotResponseFormatter.php   # Text + carousel response formatting
config/
├── mews.php                           # Mews API configuration
└── dialogflow.php                     # Dialogflow configuration
routes/
└── api.php                            # API route definitions
tests/
├── Feature/
│   ├── AuthTest.php                   # Authentication tests (6)
│   ├── AvailabilityTest.php           # Availability endpoint tests (8)
│   ├── ChatbotTest.php                # Chatbot endpoint tests (5)
│   └── ReservationsTest.php           # Reservations endpoint tests (7)
└── Unit/
    ├── MewsAvailabilityServiceTest.php   # Service unit tests (3)
    ├── DialogflowServiceTest.php         # Dialogflow fallback tests (5)
    └── ChatbotResponseFormatterTest.php  # Formatter unit tests (5)
```

---

## Getting Started

### Prerequisites

- **PHP 8.2+** with extensions: `curl`, `mbstring`, `openssl`, `pdo_sqlite`
- **Composer 2.x**

### Installation

```bash
# 1. Clone the repository
git clone <repository-url>
cd mews-hotel-api

# 2. Install dependencies
composer install

# 3. Configure environment
cp .env.example .env
php artisan key:generate

# 4. Run migrations (creates SQLite database)
php artisan migrate

# 5. Start the development server
php artisan serve
```

The API will be available at `http://localhost:8000`.

### Environment Configuration

The `.env` file includes the following Mews-specific settings (pre-configured for the demo environment):

```dotenv
# Mews Connector API Configuration
MEWS_API_URL=https://api.mews-demo.com
MEWS_CLIENT_TOKEN=E0D439EE522F44368DC78E1BFB03710C-D24FB11DBE31D4621C4817E028D9E1D
MEWS_ACCESS_TOKEN=C66EF7B239D24632943D115EDE9CB810-EA00F8FD8294692C940F6B5A8F9453D
MEWS_CLIENT_NAME="HiJiffy Mews Integration 1.0.0"
MEWS_DEFAULT_SERVICE_ID=bd26d8db-86da-4f96-9efc-e5a4654a4a94
```

> These are **public demo credentials** from the [Mews documentation](https://docs.mews.com/connector-api/guidelines/environments). For production, replace with your certified credentials.

---

## Authentication

### Choice: Laravel Sanctum (Bearer Token)

**Why Sanctum?**

- **Lightweight**: No OAuth complexity — perfect for a stateless API.
- **Native Laravel**: First-party package, excellent integration with the framework.
- **Token-based**: Issues plain-text bearer tokens stored as hashed values in the database.
- **Scoping**: Supports token abilities/scopes for future fine-grained access control.
- **Revocation**: Tokens can be individually revoked (logout endpoint).

### How it works

1. Register or login to get a Bearer token
2. Include the token in all subsequent requests:
   ```
   Authorization: Bearer <your-token>
   ```
3. Unauthenticated requests return `401 Unauthorized`

---

## API Endpoints

### Auth Endpoints

#### Register

```http
POST /api/auth/register
Content-Type: application/json

{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123"
}
```

**Response (201)**:
```json
{
    "message": "User registered successfully.",
    "user": { "id": 1, "name": "John Doe", "email": "john@example.com" },
    "token": "1|abc123..."
}
```

#### Login

```http
POST /api/auth/login
Content-Type: application/json

{
    "email": "john@example.com",
    "password": "password123"
}
```

#### Logout

```http
POST /api/auth/logout
Authorization: Bearer <token>
```

---

### Availability Endpoint

```http
GET /api/mews/availability
Authorization: Bearer <token>
```

#### Query Parameters

| Parameter    | Type   | Required | Description                         |
|-------------|--------|----------|-------------------------------------|
| property_id | string | ✅       | Mews ServiceId for accommodation    |
| check_in    | date   | ✅       | YYYY-MM-DD, must be today or later  |
| check_out   | date   | ✅       | YYYY-MM-DD, must be after check_in  |
| adults      | int    | ✅       | Number of adults (≥1)               |

#### Example Request

```bash
curl -X GET "http://localhost:8000/api/mews/availability?\
property_id=bd26d8db-86da-4f96-9efc-e5a4654a4a94&\
check_in=2026-06-01&\
check_out=2026-06-03&\
adults=2" \
-H "Authorization: Bearer <your-token>" \
-H "Accept: application/json"
```

#### Success Response (200)

```json
{
    "property_id": "bd26d8db-86da-4f96-9efc-e5a4654a4a94",
    "check_in": "2026-06-01",
    "check_out": "2026-06-03",
    "nights": 2,
    "adults": 2,
    "currency": "EUR",
    "rooms": [
        {
            "room_description": "Standard Double Room",
            "price": 180.00,
            "currency": "EUR"
        },
        {
            "room_description": "Superior Double Room",
            "price": 220.00,
            "currency": "EUR"
        }
    ]
}
```

#### No Availability Response (200)

```json
{
    "property_id": "...",
    "check_in": "2026-06-01",
    "check_out": "2026-06-03",
    "nights": 2,
    "adults": 2,
    "currency": "EUR",
    "rooms": []
}
```

#### Business Rules

- `check_out` must be after `check_in`
- Number of nights = `check_out` - `check_in`
- Only rooms **available for all nights** in the range are returned
- Only rooms that **support at least the requested number of adults** are included
- Prices represent the **total stay price** (sum of all nightly prices)
- Currency is included in each room and at the top level

#### Mews API Integration

The endpoint orchestrates multiple Mews API calls:

1. `services/getAvailability` → Get availability per resource category
2. `resources/getAll` → Get resource categories (room types) with capacity info
3. `rates/getAll` → Get active rates
4. `rates/getPricing` → Get nightly pricing per category

---

### Reservations Endpoint

```http
GET /api/mews/reservations
Authorization: Bearer <token>
```

#### Query Parameters

| Parameter    | Type   | Required | Description                           |
|-------------|--------|----------|---------------------------------------|
| property_id | string | ✅       | Mews ServiceId                        |
| check_in    | date   | ✅       | Filter by check-in date (YYYY-MM-DD)  |
| check_out   | date   | ❌       | Filter by check-out date (YYYY-MM-DD) |
| status      | string | ❌       | Filter: confirmed, started, etc.      |

#### Example Request

```bash
curl -X GET "http://localhost:8000/api/mews/reservations?\
property_id=bd26d8db-86da-4f96-9efc-e5a4654a4a94&\
check_in=2026-06-01&\
status=confirmed" \
-H "Authorization: Bearer <your-token>" \
-H "Accept: application/json"
```

#### Success Response (200)

```json
{
    "property_id": "bd26d8db-86da-4f96-9efc-e5a4654a4a94",
    "check_in": "2026-06-01",
    "status": "confirmed",
    "reservations": [
        {
            "reservation_id": "res_987654",
            "status": "confirmed",
            "first_name": "John",
            "last_name": "Doe",
            "email": "john.doe@email.com",
            "phone_number": "+351912345678",
            "booking_channel": "Connector API",
            "room_state": "assigned",
            "room_number": "204",
            "room_type": "Double Room",
            "room_category": "Room",
            "check_in": "2026-06-01",
            "check_out": "2026-06-03"
        }
    ]
}
```

> Missing optional data is returned as `null`, never omitted.

---

### Chatbot Endpoint (Bonus)

```http
POST /api/chatbot/message
Authorization: Bearer <token>
Content-Type: application/json
```

#### Request Body

```json
{
    "message": "Do you have rooms from June 1 to June 3 for 2 adults?",
    "session_id": "optional-unique-session-id",
    "property_id": "optional-property-id"
}
```

#### Success Response (200)

```json
{
    "session_id": "abc-123",
    "intent": "CheckAvailability",
    "text": "Yes! We have 2 room(s) available from June 1, 2026 to June 3, 2026 (2 nights) for 2 adults:\n\n• Standard Double Room – €180.00\n• Superior Double Room – €220.00\n\nWould you like to make a reservation?",
    "carousel": {
        "type": "carousel",
        "items": [
            { "title": "Standard Double Room", "subtitle": "€180.00 for your stay" },
            { "title": "Superior Double Room", "subtitle": "€220.00 for your stay" }
        ]
    },
    "availability": { "..." }
}
```

#### Architecture Flow

```
User Message → Laravel → Dialogflow detectIntent → Intent + Params
                                                         ↓
                                     Laravel Business Logic
                                                         ↓
                                     Mews Availability API
                                                         ↓
                                     Formatted Response → User
```

**Note**: If Dialogflow is not configured (no `DIALOGFLOW_PROJECT_ID`), the system falls back to a built-in NLP engine using regex patterns for intent detection and parameter extraction. This allows the chatbot to work out-of-the-box without Google Cloud credentials.

---

## Error Handling

| Scenario                 | Status Code | Response                                    |
|--------------------------|-------------|---------------------------------------------|
| Missing/invalid params   | 422         | `{ "message": "Validation failed", "errors": { ... } }` |
| Unauthenticated          | 401         | `{ "message": "Unauthorized..." }`          |
| Mews API error           | 502         | `{ "message": "Mews API error: ..." }`      |
| Rate limit exceeded      | 429         | `{ "message": "Too many requests..." }`     |

### Example Validation Error

```json
{
    "message": "Validation failed",
    "errors": {
        "check_out": ["The check_out date must be after check_in."],
        "adults": ["The number of adults must be at least 1."]
    }
}
```

### Mews API Error Handling

- Connection failures are retried up to 3 times with 500ms backoff
- 5xx errors from Mews are retried; 4xx errors are not
- 429 (rate limit) from Mews is propagated to the client
- All Mews errors are logged and mapped to HTTP 502

---

## Rate Limiting

| Endpoint              | Limit           | Scope           |
|-----------------------|-----------------|-----------------|
| `/api/mews/availability` | 100 req/hour | Per API token   |
| All API endpoints     | 100 req/hour    | Per API token   |

When the limit is exceeded:

```json
HTTP/1.1 429 Too Many Requests

{
    "message": "Too many requests. Please try again later."
}
```

---

## Testing

```bash
# Run all tests
php artisan test

# Run with verbose output
php artisan test --verbose

# Run specific test file
php artisan test --filter=AvailabilityTest

# Run only unit tests
php artisan test --testsuite=Unit

# Run only feature tests
php artisan test --testsuite=Feature
```

### Test Coverage

| Suite    | Tests | Description                              |
|----------|-------|------------------------------------------|
| Auth     | 6     | Register, login, logout, 401 scenarios   |
| Availability | 8 | Validation, mock responses, error handling |
| Reservations | 7 | Validation, mock responses, filters      |
| Chatbot  | 5     | Intent handling, missing params, errors  |
| Unit: Availability | 3 | Service logic with mocked API client |
| Unit: Dialogflow   | 5 | Fallback NLP intent detection        |
| Unit: Formatter    | 5 | Text and carousel response formatting |
| **Total** | **41** | **155 assertions**                     |

---

## Dialogflow Setup (Bonus)

### Without Dialogflow (Default)

The chatbot works out-of-the-box with a **built-in NLP fallback** that uses regex patterns to:
- Detect availability intent from keywords
- Extract dates, number of adults
- Handle natural language phrases like "tomorrow", "one night", etc.

### With Dialogflow ES

1. Create a project in [Google Cloud Console](https://console.cloud.google.com)
2. Enable the **Dialogflow API**
3. Create a Dialogflow ES agent
4. Create a `CheckAvailability` intent with training phrases:
   - "Do you have rooms from June 1 to June 3 for 2 adults?"
   - "Check availability tomorrow for one night for two people"
   - "Any rooms available next weekend for 3 adults?"
5. Add required parameters: `check_in` (Date), `check_out` (Date), `adults` (Number)
6. Create a service account and download the JSON credentials
7. Configure `.env`:

```dotenv
DIALOGFLOW_PROJECT_ID=your-project-id
DIALOGFLOW_CREDENTIALS_PATH=/path/to/credentials.json
DIALOGFLOW_LANGUAGE_CODE=en
```

---

## Design Decisions & Assumptions

### Architecture

- **Service Layer Pattern**: Controllers are thin; all business logic lives in dedicated services (`MewsAvailabilityService`, `MewsReservationService`), making the code testable and maintainable.
- **API Client Abstraction**: `MewsApiClient` encapsulates all HTTP communication with Mews, including authentication, retries, and error handling.
- **Form Request Validation**: Each endpoint has its own `FormRequest` class for clean, reusable validation.
- **Singleton Services**: Services are registered as singletons in the container for efficiency.

### Authentication

- **Laravel Sanctum** was chosen over Passport (OAuth2) because the requirements call for simple token-based authentication without the complexity of OAuth flows, scopes, or third-party authorization.

### Mews API Mapping

- `property_id` maps to Mews `ServiceId` (the Accommodation bookable service).
- Room availability is determined by cross-referencing `services/getAvailability` (available count per category) with `resources/getAll` (category capacity) and `rates/getPricing` (pricing).
- The demo environment uses the Gross Pricing model (prices include tax).
- Room capacity check uses `NormalBedCount + ExtraBedCount` from resource categories.

### Chatbot

- The chatbot uses a **dual-mode architecture**: Dialogflow ES for production NLP, with a built-in regex fallback for development/testing.
- All business logic stays in Laravel — Dialogflow is used **only** for intent detection and parameter extraction.
- Responses include both a **text message** and an optional **carousel** (cards).

### Error Handling

- All Mews API errors are caught, logged, and mapped to appropriate HTTP status codes.
- The API never exposes internal error details in production; only safe, user-friendly messages.
- Retry logic (3 attempts with 500ms sleep) handles transient Mews API failures.

---

## License

This project was built as a technical challenge for HiJiffy.
