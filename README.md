# 🚀 API Blog — REST & GraphQL (Laravel 13)

> API de blog en Laravel, accessible en REST (`/api/v1`) et en GraphQL (`/graphql`), avec authentification par token (Sanctum).

---

## 🌟 Fonctionnalités

- Articles : brouillons, publication programmée, catégories, tags, image, extrait, vues, historique
- Commentaires avec réponses, likes et modération
- Favoris, suivi d’auteurs et de catégories, notifications
- Comptes : vérification d’email, mot de passe oublié, profil, export, suppression
- Administration : utilisateurs et rôles, signalements, suspension, corbeille, journal des actions
- Sécurité : double authentification des admins, changement d’email confirmé, images nettoyées
- Exploitation : files d’attente, sauvegardes, script de déploiement, documentation OpenAPI

## 📦 Prérequis

PHP 8.5 ou plus avec l’extension `gd` (`exif` et `zip` recommandées), Composer et une base de données (SQLite, MySQL ou PostgreSQL).

## 🛠 Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve
```

Dans un second terminal, pour envoyer les emails et les notifications :

```bash
php artisan queue:work
```

Tâche cron (articles programmés, purge des tokens, sauvegardes) :

```cron
* * * * * cd /chemin/du/projet && php artisan schedule:run >> /dev/null 2>&1
```

## 🔧 Configuration

| Variable | Rôle |
|---|---|
| `FRONTEND_URL` | Base du lien de réinitialisation (`/reset-password`) |
| `CORS_ALLOWED_ORIGINS` | Origines autorisées, séparées par des virgules |
| `SANCTUM_EXPIRATION` | Durée des tokens en minutes (10080 = 7 jours) |
| `MAIL_MAILER` | Envoi des emails |
| `QUEUE_CONNECTION` | File d’attente (`database`) |
| `ADMIN_2FA_REQUIRED` | Double authentification obligatoire (activée par défaut en production) |
| `LOG_STACK`, `LOG_SLACK_WEBHOOK_URL` | Alertes d’erreurs sur Slack (optionnel) |

## 🔐 Rôles

| Action | Lecteur | Rédacteur | Admin |
|---|---|---|---|
| Lire, commenter, aimer, signaler | oui | oui | oui |
| Écrire des articles | non | les siens | tous |
| Créer des tags | non | oui | oui |
| Gérer les catégories, modifier les tags | non | non | oui |
| Modérer, suspendre, gérer les rôles | non | non | oui |
| Restaurer depuis la corbeille | non | ses articles | tout |

L’inscription crée toujours un lecteur. Pour promouvoir un compte, utiliser `php artisan tinker`.

Sans email vérifié, un compte peut seulement lire et gérer son compte.

Mot de passe : 12 caractères minimum, avec majuscule, minuscule, chiffre et caractère spécial.

## 🔑 Double authentification (admins)

1. `POST /api/v1/auth/2fa/setup` avec `password` : renvoie le secret et l’URL `otpauth://`.
2. L’ajouter dans une application d’authentification (générer un QR code à partir de l’URL si besoin).
3. `POST /api/v1/auth/2fa/confirm` avec `code` : renvoie les codes de secours, **à conserver**.

La connexion demande ensuite un champ `code` (code de l’application ou code de secours).
Quand elle est obligatoire, un admin qui ne l’a pas activée n’a accès qu’aux routes `/auth`.

## 🔌 API REST

Préfixe : `/api/v1`. 🔒 = token requis.

### Authentification et compte

| Méthode | Endpoint | Accès |
|---|---|---|
| `GET` | `/auth/email/change/{id}/{hash}` | public (lien signé) |
| `POST` | `/auth/email/change` | 🔒 |
| `POST` | `/auth/2fa/setup` | 🔒 |
| `POST` | `/auth/2fa/confirm` | 🔒 |
| `DELETE` | `/auth/2fa` | 🔒 |
| `POST` | `/auth/forgot-password` | public |
| `POST` | `/auth/reset-password` | public |
| `GET` | `/auth/email/verify/{id}/{hash}` | public |
| `POST` | `/auth/register` | public |
| `POST` | `/auth/login` | public |
| `POST` | `/auth/email/resend` | 🔒 |
| `PUT` | `/auth/password` | 🔒 |
| `GET` | `/auth/me/export` | 🔒 |
| `DELETE` | `/auth/me` | 🔒 |
| `PUT` | `/auth/me` | 🔒 |
| `GET` | `/auth/me` | 🔒 |
| `POST` | `/auth/logout` | 🔒 |

### Articles

| Méthode | Endpoint | Accès |
|---|---|---|
| `GET` | `/posts` | public |
| `GET` | `/posts/slug/{slug}` | public |
| `GET` | `/posts/drafts` | 🔒 |
| `POST` | `/posts` | 🔒 |
| `PUT` | `/posts/{post}` | 🔒 |
| `DELETE` | `/posts/{post}` | 🔒 |

### Catégories et tags

| Méthode | Endpoint | Accès |
|---|---|---|
| `GET` | `/categories` | public |
| `GET` | `/categories/{category}` | public |
| `GET` | `/tags` | public |
| `GET` | `/tags/{tag}` | public |
| `POST` | `/categories` | 🔒 |
| `PUT` | `/categories/{category}` | 🔒 |
| `DELETE` | `/categories/{category}` | 🔒 |
| `POST` | `/tags` | 🔒 |
| `PUT` | `/tags/{tag}` | 🔒 |
| `DELETE` | `/tags/{tag}` | 🔒 |

### Commentaires

| Méthode | Endpoint | Accès |
|---|---|---|
| `GET` | `/posts/{post}/comments` | public |
| `POST` | `/comments` | 🔒 |
| `PUT` | `/comments/{comment}` | 🔒 |
| `DELETE` | `/comments/{comment}` | 🔒 |
| `POST` | `/comments/{comment}/approve` | 🔒 |
| `POST` | `/comments/{comment}/reject` | 🔒 |

### Interactions

| Méthode | Endpoint | Accès |
|---|---|---|
| `GET` | `/bookmarks` | 🔒 |
| `POST` | `/posts/{post}/bookmark` | 🔒 |
| `GET` | `/posts/{post}/revisions` | 🔒 |
| `GET` | `/notifications` | 🔒 |
| `POST` | `/notifications/{id}/read` | 🔒 |
| `POST` | `/posts/{post}/report` | 🔒 |
| `POST` | `/comments/{comment}/report` | 🔒 |
| `POST` | `/posts/{post}/like` | 🔒 |
| `POST` | `/comments/{comment}/like` | 🔒 |
| `POST` | `/categories/{category}/follow` | 🔒 |
| `POST` | `/users/{user}/follow` | 🔒 |

### Administration

| Méthode | Endpoint | Accès |
|---|---|---|
| `GET` | `/admin/users` | 🔒 |
| `PUT` | `/admin/users/{user}/role` | 🔒 |
| `GET` | `/trash/{type}` | 🔒 |
| `POST` | `/trash/{type}/{id}/restore` | 🔒 |
| `GET` | `/admin/logs` | 🔒 |
| `GET` | `/reports` | 🔒 |
| `POST` | `/reports/{report}/resolve` | 🔒 |
| `POST` | `/users/{user}/ban` | 🔒 |
| `POST` | `/users/{user}/unban` | 🔒 |

---

`{type}` vaut `posts`, `comments`, `categories` ou `tags`.

## 📖 Documentation OpenAPI (Scramble)

- Interface : `/docs/api`
- Fichier : `/docs/api.json`, ou `php artisan scramble:export`

Accessible en local, fermée par défaut en production. GraphQL est décrit dans `graphql/schema.graphql`.

---

## 📡 GraphQL

Requêtes `POST` en JSON sur `/graphql`. Maximum 5 champs racine par requête, **1 seule mutation**.

**Queries** : `posts`, `post`, `categories`, `tags`, `me`, `bookmarks`, `notifications`, `postRevisions`, `reports`

**Mutations** : `createPost`, `updatePost`, `deletePost`, `createComment`, `updateComment`, `deleteComment`, `togglePostLike`, `toggleCommentLike`, `updateProfile`, `toggleBookmark`, `readNotification`, `toggleFollowUser`, `toggleFollowCategory`, `reportPost`, `reportComment`, `resolveReport`, `approveComment`, `rejectComment`, `banUser`, `unbanUser`

```graphql
query {
  posts(first: 10, search: "laravel") {
    data {
      title
      slug
      author { name }
      category { name }
      comments(first: 5) { content user { name } }
    }
    paginatorInfo { total currentPage lastPage }
  }
}
```

```graphql
mutation {
  createPost(title: "Mon article", content: "Texte", category_id: 1, status: PUBLISHED) {
    id
    slug
  }
}
```

L’inscription, la connexion, l’envoi de fichiers et la gestion des catégories et des tags passent par REST.

---

## 📂 Structure

```
app/
├── DTOs/            # Données entre requêtes et services
├── GraphQL/         # Résolveurs et mutations
├── Http/            # Contrôleurs, middlewares, requêtes, resources
├── Models/
├── Policies/        # Autorisations
├── Repositories/    # Accès aux données
└── Services/        # Logique métier
graphql/schema.graphql
routes/api.php
tests/Feature/
```

---

## 🧪 Tests

```bash
php artisan test
composer audit
```

## 💾 Sauvegardes

```bash
php artisan app:backup --keep=14
```

La base et les fichiers publics sont enregistrés dans `storage/backups` (`mysqldump` ou `pg_dump` requis hors SQLite). Copier ces fichiers hors du serveur.

## 🛡 Mise en production

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS
- Sauvegarder régulièrement la base et `storage/app/public`
- Après un changement de schéma GraphQL : `php artisan lighthouse:clear-cache`
- Garder `php artisan queue:work` actif avec Supervisor ou systemd
- Déployer avec `./deploy.sh` (Linux) : en cas d’échec, le site reste en maintenance
