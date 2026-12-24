# API Blog

API Laravel de blog : REST (`/api/v1`) et GraphQL (`/graphql`), authentification Sanctum.

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve
```

Tâche cron à ajouter : `* * * * * cd /chemin && php artisan schedule:run`

## Comptes

- Mot de passe : 12 caractères minimum, avec majuscule, minuscule, chiffre et caractère spécial.
- Sans email vérifié : lecture et gestion du compte uniquement.
- Créer un admin : `php artisan tinker`.

## Production

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS.
- `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` et un vrai `MAIL_MAILER`.
- Sauvegarde régulière de la base et de `storage/app/public`.

## Tests

```bash
php artisan test
```
