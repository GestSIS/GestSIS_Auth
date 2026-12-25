[![CI](https://github.com/GestSIS/GestSIS_Auth/actions/workflows/main.yml/badge.svg)](https://github.com/GestSIS/GestSIS_Auth/actions/workflows/main.yml)

# GestSIS_Auth

Serveur d'authentification pour la nouvelle API GestSIS

## Installation

Installation des dépendances :

```sh
composer install
cp .env.example .env
```

Modifier le fichier `.env` afin de configurer la base de données. Attention, la création de la base de données n'est pas réalisée par ce script. La base de données pour ce serveur (GestSIS_Auth) ne doit pas
être la même que celle du serveur API (GestSIS_API).

Puis :
```sh
php artisan migrate --step
php artisan db:seed
```

`db:seed` crée les permissions, SIS et rôles de base. Les comptes de démo (`admin@gestsis.ch` / `demo@gestsis.ch`, mot de passe `apptest`) ne sont créés qu'en `APP_ENV=local` ou `testing`, jamais en production : créer le premier administrateur manuellement.

### Génération des clés

Les JWT sont signés en RS256 avec une paire de clés RSA placée dans `storage/keys` :

-   `auth-private.key` : signe les jetons, reste uniquement sur ce serveur
-   `auth-public.key` : vérifie les jetons, à copier aussi dans GestSIS_API et GestSIS_Alarm

Générer la paire sur sa propre machine ou sur le serveur, **jamais sur un site web** : la clé privée permet de créer un jeton valide pour n'importe quel compte.

```bash
cd storage/keys
openssl genrsa -out auth-private.key 4096
openssl rsa -in auth-private.key -pubout -out auth-public.key
chmod 600 auth-private.key
```

### Clé de signature des refresh tokens

Les refresh tokens sont signés en HMAC-SHA256 avec une clé propre à chaque environnement, distincte de `APP_KEY`. Générer une clé de 32 octets et la déclarer dans `.env` :

```bash
openssl rand -base64 32
# .env
REFRESH_TOKEN_HMAC_KEYS=k1:base64:<clé générée>
```

**Rotation planifiée** : ajouter la nouvelle clé en tête de liste en gardant l'ancienne (`REFRESH_TOKEN_HMAC_KEYS=k2:base64:...,k1:base64:...`). La nouvelle signe, les deux sont acceptées ; chaque refresh fait passer la session sur la nouvelle clé. Retirer l'ancienne après 90 jours (durée maximale d'une session).

**En cas de fuite** : remplacer la clé sans garder l'ancienne. Tous les refresh tokens deviennent invalides et tous les utilisateurs doivent se reconnecter (les access tokens déjà émis restent valables 60 minutes au plus).

### Remplacement des autres clés

À faire en cas de fuite, ou au moindre doute. Après toute modification d'un `.env` en production, relancer `php artisan optimize` : la configuration est en cache.

**Clés RSA des JWT**

1. Générer la nouvelle paire dans un dossier temporaire avec les commandes ci-dessus.
2. Remplacer les fichiers à la suite, sans attendre entre les serveurs : les deux clés dans `storage/keys` de GestSIS_Auth, puis `auth-public.key` dans `storage/keys` de GestSIS_API et de GestSIS_Alarm.
3. Redémarrer GestSIS_Alarm, qui ne lit la clé qu'au démarrage (`touch tmp/restart.txt`). Auth et l'API la relisent à chaque requête.
4. Supprimer le dossier temporaire et les anciennes clés.

Une seule clé est acceptée à la fois : tous les jetons déjà émis sont refusés immédiatement. Dans l'application web, les sessions ouvertes obtiennent un nouveau jeton grâce à leur refresh token, sans reconnexion. Il faut en revanche :

-   se reconnecter dans l'application mobile si son jeton a moins de 60 minutes (elle ne rafraîchit que les jetons expirés) ;
-   recommencer une connexion restée à l'étape 2FA et les usurpations de compte en cours ;
-   régénérer les jetons d'intégration longue durée (`php artisan token:generate-long-term`). Les jetons d'API créés dans l'interface restent valables : ils s'échangent contre un nouveau JWT.

En cas de fuite avérée, vérifier aussi les comptes administrateurs, les rôles et les jetons d'API : ils ont pu être modifiés avec un faux jeton.

**`APP_KEY`** (une par application)

Elle chiffre des données en base : les secrets TOTP dans Auth, les accès ASPSMS et RTA dans l'API. **Ne jamais la remplacer sans conserver l'ancienne**, sinon ces données deviennent illisibles.

1. Déplacer la valeur actuelle dans `APP_PREVIOUS_KEYS`.
2. Mettre la nouvelle dans `APP_KEY` (`php artisan key:generate --show` l'affiche sans rien modifier).

Les données existantes restent chiffrées avec l'ancienne clé jusqu'à leur prochain enregistrement : ne la retirer de `APP_PREVIOUS_KEYS` qu'une fois toutes réenregistrées. En cas de fuite, changer aussi les accès ASPSMS et RTA eux-mêmes.

**Clé SSH de déploiement**

1. Générer une nouvelle paire (`ssh-keygen -t ed25519`) et ajouter la clé publique dans `~/.ssh/authorized_keys` sur le serveur.
2. Mettre à jour le secret GitHub `STAGING_SSH_KEY` de chaque dépôt déployé, puis vérifier un déploiement.
3. Retirer l'ancienne clé de `authorized_keys`. En cas de fuite, commencer par cette étape.

**Mots de passe MySQL**

Utiliser un mot de passe différent par application. Le changer chez l'hébergeur, puis aussitôt dans le `.env` de l'application concernée. GestSIS_API utilise un seul `DB_PASSWORD` pour toutes les bases des SIS : les changer ensemble.

### Démarrage du serveur de développement

```sh
php artisan serve -port=8001
```

### Développement dans une machine virtuelle
Si le serveur de développement est lancé dans une machine virtuelle, mais que l'accès se fait depuis l'hôte, il est nécessaire d'ajouter `--host=XXX` à la commande ci-dessus.

## Intégration du système d'authentification dans une nouvelle API

Il n'est pas nécessaire de suivre les indications de cette section pour démarrer GestSIS_Auth.

### Prérequis

Pour installer les prérequis:

`composer require firebase/php-jwt`

### Copier la clé publique

Copier le fichier `storage\keys\auth-public.key` au même endroit dans votre installation.

### Ajout du drivers

Ajouter le code suivant qui se trouve dans le fichier `config/filesystems.php` dans la clé `disks`:

`'keys' => [ 'driver' => 'local', 'root' => storage_path('keys') ]`

Celà permet d'accéder à la clé précédemment créé à travers le drivers keys.

Vous devriez ainsi obtenir quelque chose comme :

```php
    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
        ],

        //...

        'keys' => [
            'driver' => 'local',
            'root' => storage_path('keys')
        ],
    ],
```

### Copier le fichier `TokenTools`

Copier le fichier `app\Auth\TokenTools.php` dans un nouveau dossier `app\Auth` dans votre projet. Ce fichier utilise le drivers `keys` pour chargé la clé publique.

## Ajout de SIS

1. Créer une nouvelle base de donnée sur le serveur avec le format suivant `DB_PREFIX + SIS_ABREVIATION`
2. Créer un utilisateur pour cette base de donnée nommée `DB_USER_PREFIX + SIS_ABREVIATION`
3. Modifier le fichier `.env` de `GestSIS_API` afin d'ajouter le nom du sis à la variable d'environement `DB_LISTE` (valeurs séparés par une virgule)
4. Pour finir, ajouter le SIS sur le serveur d'authentification en utilisant l'interface administrateur

## Tâches planifiées

Les tâches cron sont définies dans `cron.sh` :
```bash
# Rattrapage des liens sapeur/utilisateur manquants (à exécuter avant process-deactivation)
php artisan users:sync-sapeurs

# Traitement de la désactivation des comptes/rôles/accès devenus obsolètes
php artisan users:process-deactivation

# Rappels d'activation du 2FA (J-30, J-7, J-1 avant l'échéance d'obligation)
php artisan users:2fa-reminder

# Suppression des sessions terminées (inactivité ou durée maximale dépassée), et avec elles de leur IP et navigateur
php artisan sessions:prune
```

Comme pour `GestSIS_API`, ce script n'est pas branché via Docker/docker-compose : il doit être installé manuellement dans le crontab du serveur de production.

### `php artisan users:sync-sapeurs`

Récupère, pour chaque SIS, la liste `{sapeur_id: email}` remontée par `GestSIS_API` (`GET /api/v2/sapeurs-emails`, filtrée sur les sapeurs/civils **actifs** — même filtre que `sapeurs-actifs`) et crée les liens `sapeurs` manquants par correspondance d'email avec les comptes GestSIS existants — pour rattraper les cas où le lien aurait dû exister mais n'a pas été créé au moment de la confirmation d'email (email ajouté tardivement côté SIS, sapeur réactivé sous un nouvel enregistrement, etc.). Le filtre `actif` évite aussi qu'un ancien enregistrement inactif partageant un email avec un nouveau sapeur actif ne déclenche un faux conflit.

Si l'email correspond à un compte qui a déjà un **autre** sapeur lié pour ce SIS, ou si ce `sapeur_id` est déjà lié à un **autre** compte (ex. changement d'email), rien n'est créé/modifié : une exception est reportée à Sentry/Bugsink pour investigation manuelle plutôt que de risquer un mauvais rattachement automatique.

Option :
- `--dry-run` : affiche les liens qui seraient créés et les conflits détectés, sans rien écrire en base.

### `php artisan users:process-deactivation`

Croise, pour chaque SIS, la liste des sapeurs actifs remontée par `GestSIS_API` (`GET /api/v2/sapeurs-actifs`) avec les rôles et liens `sapeurs` stockés dans Auth, et :

1. **Retire immédiatement** les rôles d'un SIS dès que le sapeur qui y est lié n'y est plus actif (pas de délai, log uniquement — un rôle porte des droits métier).
2. **Marque à désactiver puis désactive** (délai de grâce configurable via `GESTSIS_DEACTIVATION_GRACE_DAYS`, 30 jours par défaut) les comptes qui n'ont plus aucun rôle et ne sont plus rattachés à aucun sapeur actif. Un email prévient l'utilisateur au moment du flag ; la désactivation révoque aussi ses refresh tokens et API tokens.
3. **Coupe l'accès à un SIS précis** (même délai de grâce) quand un sapeur y devient inactif mais reste actif dans un autre SIS — sans toucher au reste de son compte.

Options :
- `--dry-run` : affiche les actions qui seraient effectuées, sans rien écrire ni envoyer d'email.
- `--no-notify` : effectue les mêmes actions sans envoyer les emails d'avertissement (utile pour l'amorçage initial, afin de ne pas notifier d'un coup tout l'historique existant).
