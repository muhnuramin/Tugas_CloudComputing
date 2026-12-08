<div align="center">
  <img src="/assets/img/feature-rich.png" alt="FastAPI Telegram Bot" width="500px"/>
  <br><br>

  <p align="center">
    <a href="https://instagram.com/am_ahmadifar" rel="nofollow" target="_blank">
      <img src="https://img.shields.io/badge/Instagram-@am_ahmadifar-E4405F?logo=instagram&style=for-the-badge" alt="Follow on Instagram" />
    </a>
    <a href="https://t.me/amirahmadifaar" rel="nofollow" target="_blank">
      <img src="https://img.shields.io/badge/Telegram-@amirahmadifaar-26A5E4?logo=telegram&style=for-the-badge" alt="Chat on Telegram" />
    </a>
    <br><br>
    <a href="https://www.linkedin.com/in/amir-mohammad-ahmadifar-8a576b266" rel="nofollow" target="_blank">
      <img src="https://img.shields.io/badge/LinkedIn-amir-0077B5?logo=linkedin&style=for-the-badge" alt="Connect on LinkedIn" />
    </a>
    <a href="https://am-ahmadifar.ir" rel="nofollow" target="_blank">
      <img src="https://img.shields.io/badge/Website-Click-4A90E2?logo=world&style=for-the-badge" alt="Visit my Website" />
    </a>
  </p>
</div>

# FastAPI Telegram Bot

This is a **Telegram bot** built with [FastAPI](https://fastapi.tiangolo.com/) that works securely using **webhooks** and can be easily deployed with **Docker**.  
It can serve as a great template for developers who want to combine **Telegram Bots** with modern **REST APIs**.

---

# 🚀 Features
- ⚡ Powered by **FastAPI**
- 🔒 Secure communication via **webhooks**
- 🐳 Docker-ready for easy deployment
- 📦 Clean project structure to use as a **starter template**
- 🤖 Simple integration between Telegram Bot API and FastAPI

---

# 📥 Installation

1. Clone the repository:

```bash
git clone https://github.com/Amir-Ahmadifar/fastapi-telegram-bot.git
cd fastapi-telegram-bot
```

2. Create & activate virtual environment

```bash
python3 -m venv venv
source venv/bin/activate   # Linux & Mac
venv\Scripts\activate      # Windows
```

3. Install dependencies

```bash
pip install -r requirements.txt
```

4. Set environment variables
Create a .env file in the project root:

```bash
TELEGRAM_BOT_TOKEN=your_bot_token_here
TELEGRAM_WEBHOOK_URL=https://your-domain.com/webhook
TELEGRAM_WEBHOOK_SECRET_TOKEN=generate_a_random_secret
INTERNAL_API_TOKEN=share_the_same_secret_with_siakad
```

Set `TELEGRAM_WEBHOOK_SECRET_TOKEN` to a strong random value and configure the same `INTERNAL_API_TOKEN` value as `TELEGRAM_GATEWAY_INTERNAL_TOKEN` in SIAKAD. Do not expose either value publicly.
Create the shared internal Docker network once with `docker network create siakad-telegram-backend` before starting either Compose project. The SIAKAD web container and Gateway app join this network; the database containers do not. Set `SIAKAD_INTERNAL_BASE_URL=http://siakad-web` so the Gateway can reach SIAKAD over the internal network.

5. Apply database migrations and run locally

```bash
alembic upgrade head
uvicorn app.main:app --reload
```

# 🐳 Run with Docker

1. Build Docker image:

```bash
docker build -t fastapi-telegram-bot .
```

2. Run container:

```bash
docker run -d -p 8000:8000 --name telegram-bot fastapi-telegram-bot
```

# 📡 Setup Telegram Webhook

```bash
curl -X POST "https://api.telegram.org/bot<YOUR_BOT_TOKEN>/setWebhook" \
  --data-urlencode "url=<YOUR_DOMAIN>/webhook" \
  --data-urlencode "secret_token=<TELEGRAM_WEBHOOK_SECRET_TOKEN>"
```
Replace <YOUR_BOT_TOKEN> with your bot token and <YOUR_DOMAIN> with your server domain.

Check if webhook is set correctly:

```bash
curl -X GET "https://api.telegram.org/bot<YOUR_BOT_TOKEN>/getWebhookInfo"
```

## Internal message API

`/send-message` and `/messages` require the `X-Internal-Token` header. The Gateway stores each delivery status, Telegram message ID, error, destination, and a message hash for duplicate rejection; it does not store message text. Send a stable `idempotency_key` on retries of an event and a new key for each new event. Personal messages accept only positive numeric private chat IDs. Group destinations must be marked with `audience: "general"` and are intended only for non-academic notifications.

To link a personal chat, sign in to SIAKAD, generate a one-time code from Profile, then send `/start <code>` to this bot in a private chat. The code expires after 10 minutes and is stored hashed in SIAKAD. Manually entered Telegram chat IDs are not accepted as verified destinations; existing users must verify their chat again from Profile.

# 🌍 Website

Check out my personal blog: https://am-ahmadifar.ir
I’d be happy to receive any feedback or suggestions!

# 📜 License

This project is open-sourced software licensed under the Apache 2.0 license.
