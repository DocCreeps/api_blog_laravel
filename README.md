# API Blog

API de blog en Laravel, accessible en REST (`/api/v1`) et en GraphQL (`/graphql`), avec authentification par token (Sanctum).

## Fonctionnalités

- Articles : brouillons, publication programmée, catégories, tags, image, extrait, vues, historique
- Commentaires avec réponses, likes et modération
- Favoris, suivi d’auteurs et de catégories, notifications
- Comptes : vérification d’email, mot de passe oublié, profil, export, suppression
- Administration : signalements, suspension de comptes, journal des actions

## Prérequis

PHP 8.3 ou plus, Composer et une base de données (SQLite, MySQL ou PostgreSQL).

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve
```

Tâche cron (articles programmés, purge des tokens) :

```cron
* * * * * cd /chemin/du/projet && php artisan schedule:run >> /dev/null 2>&1
```

## Configuration

| Variable | Rôle |
|---|---|
| `FRONTEND_URL` | Base du lien de réinitialisation (`/reset-password`) |
| `CORS_ALLOWED_ORIGINS` | Origines autorisées, séparées par des virgules |
| `SANCTUM_EXPIRATION` | Durée des tokens en minutes (10080 = 7 jours) |
| `MAIL_MAILER` | Envoi des emails |

## Rôles

| Action | Lecteur | Rédacteur | Admin |
|---|---|---|---|
| Lire, commenter, aimer, signaler | oui | oui | oui |
| Écrire des articles | non | les siens | tous |
| Créer des tags | non | oui | oui |
| Gérer les catégories, modifier les tags | non | non | oui |
| Modérer, suspendre | non | non | oui |

L’inscription crée toujours un lecteur. Pour promouvoir un compte, utiliser `php artisan tinker`.

Sans email vérifié, un compte peut seulement lire et gérer son compte.

Mot de passe : 12 caractères minimum, avec majuscule, minuscule, chiffre et caractère spécial.

## API REST

Les routes protégées attendent l’en-tête `Authorization: Bearer <token>`.

```bash
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"moi@example.com","password":"MonMotDePasse1!"}'
```

La liste complète des routes : `php artisan route:list --path=api`.

## GraphQL

Requêtes `POST` en JSON. L’inscription, la connexion, l’envoi de fichiers et la gestion des catégories et des tags passent par REST.

```graphql
{
  posts(first: 10) {
    data { title slug author { name } }
  }
}
```

Le schéma complet est dans `graphql/schema.graphql`.

## Tests

```bash
php artisan test
composer audit
```

## Mise en production

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS
- Sauvegarder régulièrement la base et `storage/app/public`
- Après un changement de schéma GraphQL : `php artisan lighthouse:clear-cache`
