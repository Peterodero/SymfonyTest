# AfyaBridge Patient Backend — Symfony Edition

Digital Health Care Connectivity — Patient-facing REST API.

---

## Node.js → Symfony Concept Map

| Node.js / Express         | Symfony Equivalent                          |
|---------------------------|---------------------------------------------|
| `express()`               | `AbstractController` + `routes.yaml`        |
| `router.post('/path', fn)`| `#[Route('/path', methods: ['POST'])]`      |
| `req.body`                | `$request->toArray()`                       |
| `res.json({...})`         | `new JsonResponse([...])`                   |
| Sequelize Model           | Doctrine Entity (`src/Entity/`)             |
| `Model.create(data)`      | `$em->persist($entity); $em->flush()`       |
| `Model.findOne({where})`  | `$repo->findOneBy([...])`                   |
| `Model.findAll({where})`  | `$repo->findBy([...])`                      |
| `bcrypt.hash()`           | `$passwordHasher->hashPassword()`           |
| `bcrypt.compare()`        | `$passwordHasher->isPasswordValid()`        |
| `require('./service')`    | Constructor injection (autowired)           |
| middleware (auth)         | Symfony Security firewall + JWT bundle      |
| `next(err)`               | Throw exception, caught by error listener   |
| `.env`                    | `.env` + `.env.local`                       |
| `uuidv4()`                | `Uuid::v4()->toRfc4122()`                   |

---

## Project Structure

```
afyabridge-symfony/
├── config/
│   ├── packages/
│   │   ├── security.yaml          # Auth, firewalls, access control
│   │   ├── doctrine.yaml          # ORM / DB config
│   │   └── lexik_jwt_authentication.yaml
│   ├── routes.yaml                # Route loading + /api/v1 prefix
│   └── services.yaml              # DI container + event listeners
├── src/
│   ├── Controller/
│   │   ├── AuthController.php     # Register, login, OTP, refresh, logout
│   │   ├── PatientController.php  # Profile, vitals, records (Part 2)
│   │   └── ...                    # More controllers per module
│   ├── Entity/
│   │   ├── User.php               # users table
│   │   ├── OtpVerification.php    # otp_verifications table
│   │   ├── RefreshToken.php       # refresh_tokens table
│   │   └── ...
│   ├── Repository/
│   │   ├── UserRepository.php     # Custom DB queries for User
│   │   └── ...
│   ├── Service/
│   │   ├── ApiResponseService.php # Centralized JSON responses
│   │   ├── OtpService.php         # OTP generation + verification
│   │   └── JwtService.php         # Access + refresh token management
│   └── EventListener/
│       └── JwtEventListener.php   # JWT error response formatting
├── .env                           # Environment variables template
└── composer.json                  # PHP dependencies
```

---

## Setup

### 1. Install PHP dependencies
```bash
composer install
```

### 2. Generate JWT keys
```bash
mkdir -p config/jwt
openssl genpkey -out config/jwt/private.pem -aes256 -algorithm rsa -pkeyopt rsa_keygen_bits:4096
openssl pkey -in config/jwt/private.pem -out config/jwt/public.pem -pubout
```

### 3. Configure environment
```bash
cp .env .env.local
# Edit .env.local with your DB URL, JWT passphrase, Twilio keys, etc.
```

### 4. Run database migrations
```bash
php bin/console doctrine:migrations:migrate
```

### 5. Start development server
```bash
symfony server:start
# OR
php -S localhost:8000 -t public/
```

---

## API Endpoints (Part 1 — Auth)

All routes prefixed with `/api/v1`

| Method | Path                        | Description              |
|--------|-----------------------------|--------------------------|
| POST   | `/auth/register`            | Register new patient     |
| POST   | `/auth/verify`              | Verify phone OTP         |
| POST   | `/auth/resend-otp`          | Resend OTP               |
| POST   | `/auth/login`               | Login (phone or email)   |
| POST   | `/auth/forgot-password`     | Request password reset   |
| POST   | `/auth/verify-reset-code`   | Verify reset OTP         |
| POST   | `/auth/reset-password`      | Set new password         |
| POST   | `/auth/logout`              | Revoke refresh token     |
| POST   | `/auth/refresh-token`       | Rotate token pair        |
| POST   | `/auth/change-password`     | Change password (auth)   |

---

## Coming in Part 2
- `PatientController` — profile, vitals, allergies, medical records
- `SpecialistController` — browse doctors, available slots
- `AppointmentController` — book, cancel, list appointments
- More entities: `Appointment`, `Vital`, `Prescription`, etc.
