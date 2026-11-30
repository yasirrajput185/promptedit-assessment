# Pixelforge Studio - PromptEdit Take-Home Assessment

> **Senior Product Engineer Assessment Submission**  
> Candidate: **Rao Yasir Tahir (Yasir Rajput)**  
> Email: `yasirrajput185@gmail.com` | GitHub: `yasirrajput185`  
> Pixelforge Account: `yasirrajput185@gmail.com`  
> **Live Deployed App URL:** [https://finless-shield-unfiled.ngrok-free.dev](https://finless-shield-unfiled.ngrok-free.dev)  
> *Note on Staging Tunnel:* The interactive demo runs on a local staging tunnel (`ngrok`). If you plan to test the live instance and find it sleeping due to timezone differences, please contact `yasirrajput185@gmail.com` to coordinate an active session or a live technical walkthrough!

---

## 🌟 Overview & Architecture

**Pixelforge Studio** is a full-stack AI image generation platform built with **Laravel 11**, **Vue 3**, **Inertia.js**, and **Tailwind CSS**. It connects to Pixelforge's asynchronous generation API, computes precise token pricing with a **25% platform markup**, protects against financial loss via idempotent webhook processing, and delivers an intuitive, modern user experience.

### Tech Stack
* **Backend:** Laravel 11 (PHP 8.2+)
* **Frontend:** Vue 3 (Composition API) + Inertia.js + Tailwind CSS + Vite
* **Database:** SQLite (default) / PostgreSQL / MySQL
* **Testing:** Pest & PHPUnit (100% test pass rate across pricing & webhook security)
* **API Integration:** Pixelforge REST API (`POST /v1/generations`, `GET /v1/generations/{id}`, `GET /v1/pricing`, `GET /v1/usage`)

---

## 🚀 Core Features & Problem Solving

### 1. Accurate Upfront Estimation & Financial Precision
* **Real-time Live Estimator:** As users type prompts or select dimensions/quality, the UI dynamically computes token usage:
  * Text tokens: $\lceil \text{length} / 4 \rceil + 15\%$ variance buffer.
  * Image tokens: $765 \text{ tokens}$ per reference image.
  * Output tokens: Fixed lookup table based on size (`1024x1024`, `1536x1024`, `1024x1536`) and quality (`low`, `medium`, `high`).
  * Reasoning tokens: Dynamic upper bound based on quality tier.
* **+25% Markup Rule:**
  $$\text{User Price} = \text{Pixelforge Provider Cost} \times 1.25$$
* **Zero Fractional Rounding Errors:** Handled in exact decimal precision (`decimal:6`), avoiding standard float precision pitfalls.
* **Failed Generations Cost Strictly $0.00:** If a generation fails (e.g. `[fail]` test directive or provider error), the user is billed **$0.00**.

### 2. Ironclad Webhook Verification & Idempotency
* **HMAC-SHA256 Signature Verification:**
  * Validates the `Pixelforge-Signature` header (`t=<timestamp>,v1=<signature>`) against raw payload before JSON decoding.
  * Replay protection: Rejects requests where $| \text{time}() - \text{timestamp} | > 300 \text{ seconds}$.
* **Strict Deduplication:**
  * Tracks `Pixelforge-Event-Id` in the `webhook_events` table.
  * When duplicate events arrive (`Pixelforge-Delivery-Attempt: 2` or `[duplicate]` directive), the endpoint returns `204 No Content` immediately. **Users are never double-charged.**
* **Out-of-Order Delivery Protection:**
  * If network jitter causes `succeeded` to arrive before `processing`, the app locks the state in `succeeded` and ignores stale `processing` events.

### 3. Stretch Goals (Bonus Features Implemented)
* **Operator Reconciliation Report (`/admin/report`):**
  * Live operator dashboard showing credit spend, provider costs, and net platform profit for each day and each user.
  * Fetches and audits against official Pixelforge provider records via `GET /v1/usage`.
* **Credit Wallet & Pre-Generation Affordability Check:**
  * Tracks user credit balances in real-time.
  * Blocks submission if user balance cannot cover the estimated cost.
  * Includes a "Buy Credits" mock checkout with instant balance recharge ($5, $10, $25, $50).

---

## 🧪 Automated Testing

All core calculation and webhook security features are verified with automated tests:

```bash
php artisan test
```

### Test Coverage Highlights:
* `PixelforgePricingServiceTest`:
  * Validates exact token calculations matching Pixelforge worked examples.
  * Validates the 25% markup formula across all quality and size variants.
  * Validates that failed generations strictly evaluate to $0.00.
* `PixelforgeWebhookTest`:
  * Validates signature verification (accepts valid HMAC, rejects tampered signatures).
  * Validates replay attack rejection (> 300s timestamp skew).
  * Validates idempotent deduplication (duplicate webhook deliveries result in zero duplicate charges).
  * Validates atomic credit deduction upon success.

---

## 🛠️ Quick Local Setup

1. **Clone the repository:**
   ```bash
   git clone https://github.com/yasirrajput185/promptedit-assessment.git
   cd promptedit-assessment
   ```

2. **Install PHP and Node dependencies:**
   ```bash
   composer install
   npm install
   npm run build
   ```

3. **Configure Environment:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Add your Pixelforge credentials in `.env`:
   ```env
   PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
   PIXELFORGE_API_KEY=your_pixelforge_api_key_here
   PIXELFORGE_WEBHOOK_SECRET=your_pixelforge_webhook_secret_here
   ```

4. **Run Migrations & Seeders:**
   ```bash
   php artisan migrate --seed
   ```

5. **Start Development Server:**
   ```bash
   php artisan serve
   ```
   Open `http://127.0.0.1:8000` in your browser.

---

## 🔑 Demo Credentials for Reviewers

The database seeder pre-configures credentials with \$50.00 pre-loaded credit balance:

* **Reviewer Account:**
  * **Email:** `demo@promptedit.com` (or `yasirrajput185@gmail.com`)
  * **Password:** `password`
  * **Initial Balance:** \$50.00 USD
