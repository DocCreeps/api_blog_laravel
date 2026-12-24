# 🚀 API Blog — REST & GraphQL (Laravel 13)

> API de blog en Laravel, accessible en REST (`/api/v1`) et en GraphQL (`/graphql`), avec authentification par token (Sanctum).

---

## 🌟 Fonctionnalités

- Articles : brouillons, publication programmée, catégories, tags, image, extrait, vues, historique
- Commentaires avec réponses, likes et modération
- Favoris, suivi d’auteurs et de catégories, notifications
- Comptes : vérification d’email, mot de passe oublié, profil, export, suppression
- Administration : signalements, suspension de comptes, journal des actions

## 📦 Prérequis

PHP 8.3 ou plus, Composer et une base de données (SQLite, MySQL ou PostgreSQL).

## 🛠 Installation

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

## 🔧 Configuration

| Variable | Rôle |
|---|---|
| `FRONTEND_URL` | Base du lien de réinitialisation (`/reset-password`) |
| `CORS_ALLOWED_ORIGINS` | Origines autorisées, séparées par des virgules |
| `SANCTUM_EXPIRATION` | Durée des tokens en minutes (10080 = 7 jours) |
| `MAIL_MAILER` | Envoi des emails |

## 🔐 Rôles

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

## 🔌 API REST

Préfixe : `/api/v1`. 🔒 = token requis.

### Authentification et compte

| Méthode | Endpoint | Accès |
|---|---|---|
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
| `GET` | `/admin/logs` | 🔒 |
| `GET` | `/reports` | 🔒 |
| `POST` | `/reports/{report}/resolve` | 🔒 |
| `POST` | `/users/{user}/ban` | 🔒 |
| `POST` | `/users/{user}/unban` | 🔒 |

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

## 🛡 Mise en production

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS
- Sauvegarder régulièrement la base et `storage/app/public`
- Après un changement de schéma GraphQL : `php artisan lighthouse:clear-cache`
