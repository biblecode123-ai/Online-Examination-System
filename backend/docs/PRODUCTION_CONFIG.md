# Ofijan Production Configuration Guide

## Environment Variables

### Critical Production Settings

```ini
# MUST be false in production
APP_DEBUG=false
APP_ENV=production

# Queue configuration (must be running)
QUEUE_CONNECTION=database

# Cache (use Redis or database in production)
CACHE_DRIVER=redis

# Session
SESSION_DRIVER=database
SESSION_LIFETIME=120

# Sanctum (token expiration)
SANCTUM_STATEFUL_DOMAINS=ofijan.barakaagroplc.com
SESSION_DOMAIN=.barakaagroplc.com

# Mail (configure properly)
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
```

### Security Checklist

- [ ] `APP_DEBUG=false` — Never expose stack traces to users
- [ ] `APP_ENV=production` — Prevents dev-only behaviors
- [ ] Strong `APP_KEY` — Generate with `php artisan key:generate`
- [ ] Database passwords — Use 16+ char random strings
- [ ] CORS configured only for trusted origins
- [ ] Rate limiting enabled for API routes
- [ ] Sanctum token expiration set (default: unlimited — configure!)

### Queue Workers

```bash
# Run in production (supervisor config)
php artisan queue:work database --queue=default,affiliate,notifications --sleep=3 --tries=3 --max-time=3600

# Schedule
php artisan schedule:run
```

### Database Backup

Backup configured at 2:00 AM UTC daily to S3.
Verify S3 credentials and bucket permissions.

## Performance Configuration

### Cache Configuration

```ini
CACHE_DRIVER=redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### Session Configuration

```ini
SESSION_DRIVER=redis
SESSION_LIFETIME=120
```

## Monitoring

- [ ] Configure Laravel Horizon for queue monitoring
- [ ] Set up failed jobs notification
- [ ] Configure Laravel Telescope (development only)
- [ ] Set up application health check endpoint
