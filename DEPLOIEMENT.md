# Installation d'InterTrack sur Windows Server avec IIS

Guide pas à pas, à suivre dans l'ordre. Les commandes se lancent avec les droits **administrateur**.

## 0. Valeurs à adapter

| Élément | Valeur utilisée dans ce guide |
|---|---|
| Dossier de l'application | `C:\inetpub\intertrack` |
| Dossier de PHP | `C:\PHP` |
| Adresse | `intertrack.mondomaine.com` |
| Nom du site et du pool IIS | `InterTrack` |
| Base et utilisateur MySQL | `intertrack` |

> L'application doit être à la **racine** d'un domaine ou sous-domaine. Un sous-dossier (`mondomaine.com/intertrack`) ne fonctionne pas avec les notifications.

## 1. Prérequis

- Windows Server 2019 ou plus récent.
- Un nom DNS qui pointe vers le serveur.
- Un certificat HTTPS **reconnu par les appareils des utilisateurs**.
- Les ouvertures réseau décrites dans l'[annexe pour le service sécurité](#annexe--demande-douverture-réseau-pour-le-service-sécurité), à demander **avant** l'installation.

À télécharger :

| Logiciel | Remarque |
|---|---|
| PHP 8.3 ou plus, **x64 Non Thread Safe (NTS)** | <https://windows.php.net/download> |
| Visual C++ Redistributable x64 | Version indiquée sur la page de téléchargement de PHP |
| IIS URL Rewrite 2.1 | <https://www.iis.net/downloads/microsoft/url-rewrite> |
| MySQL Server 8 ou plus | Installé comme **service Windows** |
| Composer | <https://getcomposer.org/download/> |

## 2. Activer IIS (PowerShell administrateur)

```powershell
Install-WindowsFeature Web-Server, Web-CGI, Web-Mgmt-Console -IncludeManagementTools
```

N'installez **pas** la fonctionnalité « Publication WebDAV » : elle bloque certaines requêtes de l'application.

Installez ensuite **URL Rewrite**.

## 3. Installer PHP

1. Décompressez PHP dans `C:\PHP`.
2. Copiez `C:\PHP\php.ini-production` en `C:\PHP\php.ini`.
3. Modifiez ces lignes dans `php.ini` (retirez le `;` en début de ligne) :

```ini
extension_dir = "ext"
extension=curl
extension=fileinfo
extension=gd
extension=ldap
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=zip

cgi.force_redirect = 0
cgi.fix_pathinfo = 1
fastcgi.impersonate = 1

expose_php = Off
upload_max_filesize = 4M
post_max_size = 8M
memory_limit = 256M

curl.cainfo = "C:\PHP\extras\ssl\cacert.pem"
openssl.cafile = "C:\PHP\extras\ssl\cacert.pem"

zend_extension=opcache
opcache.enable=1
```

4. Téléchargez <https://curl.se/ca/cacert.pem> et placez-le dans `C:\PHP\extras\ssl\`.
5. Ajoutez `C:\PHP` à la variable `Path` du système.

## 4. Variable OPENSSL_CONF (obligatoire pour les notifications push)

Dans une **invite de commandes administrateur** :

```bat
setx /M OPENSSL_CONF "C:\PHP\extras\ssl\openssl.cnf"
```

**Redémarrez le serveur** pour que IIS et le planificateur de tâches la prennent en compte.

Vérification, dans une nouvelle invite de commandes (le résultat doit être `bool(true)`) :

```bat
php -r "var_dump((bool) openssl_pkey_new(['curve_name'=>'prime256v1','private_key_type'=>OPENSSL_KEYTYPE_EC]));"
```

## 5. Créer la base de données

Connectez-vous avec `mysql -u root -p`, puis (choisissez un mot de passe fort) :

```sql
CREATE DATABASE intertrack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'intertrack'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_FORT';
GRANT ALL PRIVILEGES ON intertrack.* TO 'intertrack'@'localhost';
FLUSH PRIVILEGES;
```

## 6. Copier l'application

Copiez le projet dans `C:\inetpub\intertrack` **sans** les éléments propres au poste de développement :

| À ne pas copier | Raison |
|---|---|
| `.env` | Contient les réglages et mots de passe du poste de développement |
| `vendor\` | Réinstallé sur le serveur |
| `bootstrap\cache\*.php` | Caches du poste de développement |
| Contenu de `storage\logs\`, `storage\framework\views\`, `storage\framework\sessions\` | Fichiers temporaires (gardez les dossiers) |
| `storage\app\private\photos\` | Photos de test |
| `demarrer.bat` | Réservé au développement |

Vérifiez que `public\web.config` est bien présent.

## 7. Créer le fichier `.env`

Créez `C:\inetpub\intertrack\.env` :

```ini
APP_NAME=InterTrack
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://intertrack.mondomaine.com
APP_TIMEZONE=Africa/Djibouti
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=intertrack
DB_USERNAME=intertrack
DB_PASSWORD="MOT_DE_PASSE_FORT"

SESSION_DRIVER=database
SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

VAPID_SUBJECT=mailto:informatique@mondomaine.com
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=
```

## 8. Installer l'application

Dans une invite de commandes administrateur :

```bat
cd /d C:\inetpub\intertrack
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan webpush:vapid --force
php artisan migrate --force
php artisan db:seed --force
php artisan optimize
```

- `db:seed` crée uniquement le compte `admin` (mot de passe `admin12345`, à changer à l'étape 12).
- **Ne lancez jamais** `DemoSeeder` ni `HistorySeeder` en production.
- Ne relancez pas `key:generate` ni `webpush:vapid` par la suite : les sessions seraient perdues et tous les appareils devraient se réabonner.

## 9. Configurer IIS

### 9.1 Déclarer PHP (invite de commandes administrateur)

```bat
cd /d %windir%\system32\inetsrv

appcmd set config -section:system.webServer/fastCgi /+"[fullPath='C:\PHP\php-cgi.exe',maxInstances='8',instanceMaxRequests='10000']" /commit:apphost

appcmd set config -section:system.webServer/fastCgi /+"[fullPath='C:\PHP\php-cgi.exe'].environmentVariables.[name='PHP_FCGI_MAX_REQUESTS',value='10000']" /commit:apphost

appcmd set config -section:system.webServer/fastCgi /+"[fullPath='C:\PHP\php-cgi.exe'].environmentVariables.[name='OPENSSL_CONF',value='C:\PHP\extras\ssl\openssl.cnf']" /commit:apphost

appcmd set config -section:system.webServer/handlers /+"[name='PHP-FastCGI',path='*.php',verb='*',modules='FastCgiModule',scriptProcessor='C:\PHP\php-cgi.exe',resourceType='Either']" /commit:apphost
```

### 9.2 Créer le pool et le site

```bat
appcmd add apppool /name:InterTrack /managedRuntimeVersion:""

appcmd add site /name:InterTrack /physicalPath:"C:\inetpub\intertrack\public" /bindings:http/*:80:intertrack.mondomaine.com

appcmd set app "InterTrack/" /applicationPool:InterTrack

appcmd set config "InterTrack" -section:system.webServer/security/authentication/anonymousAuthentication /userName:"" /commit:apphost
```

Le chemin physique du site est le dossier **`public`**, jamais la racine du projet : sinon le fichier `.env` serait exposé.

### 9.3 Droits sur les fichiers

```bat
icacls "C:\inetpub\intertrack" /grant "IIS AppPool\InterTrack:(OI)(CI)RX" /T
icacls "C:\inetpub\intertrack\storage" /grant "IIS AppPool\InterTrack:(OI)(CI)M" /T
icacls "C:\inetpub\intertrack\bootstrap\cache" /grant "IIS AppPool\InterTrack:(OI)(CI)M" /T
iisreset
```

## 10. Activer HTTPS

- **Certificat public gratuit** (serveur accessible depuis Internet) : utilisez [win-acme](https://www.win-acme.com/), qui crée la liaison HTTPS et renouvelle le certificat automatiquement.
- **Certificat de votre organisation** : importez-le, puis dans le Gestionnaire IIS : site `InterTrack` → *Liaisons* → *Ajouter* → `https`, port 443, nom d'hôte `intertrack.mondomaine.com`.

Ouvrez le port 443 (et 80) dans le pare-feu.

Une fois HTTPS vérifié, redirigez le HTTP : ajoutez cette règle dans `public\web.config`, **avant** la règle `InterTrack` :

```xml
<rule name="Forcer HTTPS" stopProcessing="true">
    <match url="(.*)" />
    <conditions>
        <add input="{HTTPS}" pattern="^OFF$" />
    </conditions>
    <action type="Redirect" url="https://{HTTP_HOST}/{R:1}" redirectType="Permanent" />
</rule>
```

## 11. Tâche planifiée (retards et oublis de retour)

```bat
schtasks /create /tn "InterTrack" /sc minute /mo 1 /ru SYSTEM /tr "C:\PHP\php.exe C:\inetpub\intertrack\artisan schedule:run"
```

Vérification :

```bat
schtasks /run /tn "InterTrack"
schtasks /query /tn "InterTrack" /v /fo list
```

« Dernier résultat » doit valoir `0`. Aucune fenêtre ni aucun autre service n'est nécessaire.

### Variante : un service Windows permanent (NSSM)

Au lieu de la tâche planifiée, la commande `php artisan schedule:work` peut tourner en continu : elle déclenche elle-même les tâches chaque minute (alertes de retard, courriel des ouvertures de session à 15 h…). Installez-la comme **service Windows** avec [NSSM](https://nssm.cc/download) pour qu'elle démarre avec le serveur et redémarre seule si elle s'arrête. **Choisissez l'une ou l'autre : ne gardez pas la tâche planifiée en même temps.**

1. Téléchargez NSSM, puis copiez `win64\nssm.exe` dans `C:\Tools\` (par exemple).
2. Dans une invite de commandes **administrateur** :

```bat
C:\Tools\nssm.exe install InterTrackScheduler "C:\PHP\php.exe" "C:\inetpub\intertrack\artisan schedule:work"
C:\Tools\nssm.exe set InterTrackScheduler AppDirectory "C:\inetpub\intertrack"
C:\Tools\nssm.exe set InterTrackScheduler DisplayName "InterTrack - planificateur"
C:\Tools\nssm.exe set InterTrackScheduler Start SERVICE_AUTO_START
C:\Tools\nssm.exe set InterTrackScheduler AppExit Default Restart
C:\Tools\nssm.exe set InterTrackScheduler AppRestartDelay 5000
C:\Tools\nssm.exe set InterTrackScheduler AppStdout "C:\inetpub\intertrack\storage\logs\scheduler.log"
C:\Tools\nssm.exe set InterTrackScheduler AppStderr "C:\inetpub\intertrack\storage\logs\scheduler.log"
C:\Tools\nssm.exe set InterTrackScheduler AppRotateFiles 1
C:\Tools\nssm.exe set InterTrackScheduler AppRotateBytes 5000000
C:\Tools\nssm.exe start InterTrackScheduler
```

3. Vérification : `sc query InterTrackScheduler` doit afficher `RUNNING`, et `storage\logs\scheduler.log` montre une ligne par tâche exécutée. Pour un essai complet, déposez une demande d'ouverture de session puis regardez le journal à l'heure limite (ou lancez `php artisan sessions:send --force`).

À savoir :

- **Après chaque mise à jour du code**, redémarrez le service (`C:\Tools\nssm.exe restart InterTrackScheduler`) : le processus garde en mémoire le code chargé au démarrage. Faites-le aussi après un `php artisan config:cache`.
- Le service tourne par défaut sous le compte système, qui peut écrire dans `storage`. Si vous le faites tourner sous un autre compte (`nssm set InterTrackScheduler ObjectName …`), donnez-lui les droits d'écriture sur `storage` et `bootstrap\cache`.
- Arrêt et suppression : `nssm stop InterTrackScheduler` puis `nssm remove InterTrackScheduler confirm`.

## 12. Première configuration dans l'application

1. Ouvrez `https://intertrack.mondomaine.com` et connectez-vous avec `admin` / `admin12345`.
2. L'application **impose un nouveau mot de passe** (10 caractères minimum, lettres et chiffres).
3. Activez la **double authentification** (icône en forme de clé) et conservez les codes de secours en lieu sûr.
4. Menu **Horaires** : vérifiez l'horaire normal, ajoutez la période d'été et les jours fériés.
5. Créez le département, les services, les sections et les éventuelles cellules (équipes rattachées directement au département), puis les comptes.

### Demandes de congé

Copiez l'en-tête (image PNG, par exemple le logo et les titres de l'établissement) dans `storage\app\leave\header.png` et ajoutez dans `.env` les lignes `LEAVE_CITY`, `LEAVE_EMPLOYER` et `LEAVE_DIRECTOR` (voir le `README.md`). Sans image, la feuille s'imprime avec le nom de l'application en tête. La génération des PDF n'a besoin ni d'internet ni de programme supplémentaire : tout est installé par `composer install`.

### Ouverture de session hors des heures de travail

Dans `.env`, renseignez `ACCESS_MAIL_TO` (adresses de la DSI-Système, séparées par des virgules) et la messagerie `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, puis `php artisan config:cache`. Le courriel part **tout seul à l'heure limite** (`ACCESS_CUTOFF`, 15:00 par défaut) : il faut donc que la tâche planifiée `schedule:run` tourne chaque minute (voir plus haut). Avec `MAIL_MAILER=log`, les courriels sont seulement écrits dans `storage\logs\laravel.log`. Pour tester sans attendre : déposez une demande puis lancez `php artisan sessions:send --force`.

### Connexion avec l'annuaire (facultatif)

Suivez la section « Connexion avec l'annuaire » du `README.md` : certificat dans `storage\app\ldap\ca.pem`, variables `LDAP_*` dans `.env`, puis `php artisan config:cache`. Le serveur doit pouvoir joindre les contrôleurs de domaine en **TCP 636**. Surveillez la date d'expiration du certificat de l'autorité : au-delà, plus personne ne peut se connecter (sauf les administrateurs).

## 13. Liste de vérification

- [ ] La page de connexion s'affiche en HTTPS, avec sa mise en forme.
- [ ] `https://intertrack.mondomaine.com/.env` renvoie une erreur 404.
- [ ] Un agent signale un départ et son chef le voit.
- [ ] Notifications → **Activer** → **Envoyer un test** : la notification arrive.
- [ ] La tâche planifiée a un dernier résultat `0` (ou le service `InterTrackScheduler` est `RUNNING`).
- [ ] Une photo de profil peut être envoyée.
- [ ] La ligne `ACCESS_RELAX` est absente du `.env` (ou à `false`) : aucun bandeau « Mode essai actif » ne s'affiche. En `APP_ENV=production`, le mode essai est de toute façon désactivé.
- [ ] Le mot de passe `admin12345` ne fonctionne plus.
- [ ] La double authentification de l'administrateur est active.
- [ ] L'horloge du serveur est synchronisée (`w32tm /query /status`) : les codes MFA en dépendent.

Sur iPhone (iOS 16.4 ou plus), ajoutez d'abord l'application à l'écran d'accueil avant d'activer les notifications.

## 14. Sauvegardes

À sauvegarder chaque jour :

| Élément | Comment |
|---|---|
| Base de données | `mysqldump -u intertrack -p --no-tablespaces intertrack > D:\sauvegardes\intertrack.sql` |
| `C:\inetpub\intertrack\.env` | Copie du fichier (contient les clés) |
| `C:\inetpub\intertrack\storage\app\private` | Copie du dossier (photos) |

Conservez ces sauvegardes dans un emplacement protégé. Sans la clé `APP_KEY` du fichier `.env`, les doubles authentifications de la base sauvegardée sont inutilisables.

## 15. Mettre à jour l'application

```bat
cd /d C:\inetpub\intertrack
php artisan down
```

1. Sauvegardez la base, `.env` et les photos.
2. Copiez les nouveaux fichiers (mêmes exclusions qu'à l'étape 6, et **sans écraser `.env` ni `storage`**). Si vous avez ajouté la redirection HTTPS, conservez votre `public\web.config`.
3. Puis :

```bat
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
iisreset
php artisan up
```

Après toute modification de `.env`, relancez `php artisan optimize`.

## 16. Dépannage

Journaux de l'application : `C:\inetpub\intertrack\storage\logs\`.

| Symptôme | Cause probable et solution |
|---|---|
| Erreur **500.19** | URL Rewrite non installé, ou `web.config` invalide |
| Erreur **404** sur toutes les pages sauf l'accueil | URL Rewrite absent ou `web.config` manquant dans `public` |
| Erreur **500** ou page blanche | Consultez les journaux ; vérifiez les droits (9.3) et `.env` |
| « Permission denied » sur `storage` | Relancez les commandes `icacls` |
| Erreur **419** à la connexion | Accès en HTTP alors que `SESSION_SECURE_COOKIE=true` : utilisez HTTPS |
| Erreur de connexion à la base | Service MySQL arrêté ou identifiants erronés dans `.env` |
| Aucune notification push | `OPENSSL_CONF` absente, accès Internet bloqué, certificat non reconnu, ou notifications désactivées sur l'appareil |
| Erreur « cURL error 60 » dans les journaux | `cacert.pem` manquant (étape 3) |
| Retards jamais signalés application fermée | Tâche planifiée absente ou en erreur (étape 11) |
| « Opcode handlers are unusable due to ASLR » | Dans `php.ini`, mettez `opcache.enable=0`, puis `iisreset` |
| Codes MFA toujours refusés | Horloge du serveur ou du téléphone décalée : `w32tm /resync` |
| Administrateur bloqué par le MFA (téléphone et codes perdus) | Sur le serveur : `php artisan mfa:reset admin` |
| Heures décalées | Vérifiez `APP_TIMEZONE`, puis `php artisan optimize` |

---

## Annexe : demande d'ouverture réseau pour le service sécurité

Cette annexe peut être transmise telle quelle.

**Objet.** InterTrack est une application web interne qui signale les départs en intervention et les sorties du personnel. Elle sera hébergée sur un serveur Windows (IIS). Les ouvertures ci-dessous servent à ses **notifications push**, reçues même lorsque l'application est fermée. Aucun accès Internet général n'est demandé.

| Information à compléter | Valeur |
|---|---|
| Nom et adresse IP du serveur | |
| Adresse de l'application | `https://intertrack.mondomaine.com` |
| Responsable de l'application | |
| Date souhaitée | |

### A. Flux permanents du serveur

Sens **sortant** uniquement, **TCP 443 (HTTPS)**, avec résolution DNS. Aucune connexion entrante depuis ces services n'est nécessaire.

| Source | Destination | Port | Pour les appareils utilisant |
|---|---|---|---|
| Serveur InterTrack | `fcm.googleapis.com` | TCP 443 | Chrome (PC et Android) |
| Serveur InterTrack | `*.notify.windows.com` | TCP 443 | Edge sous Windows |
| Serveur InterTrack | `*.push.services.mozilla.com` | TCP 443 | Firefox |
| Serveur InterTrack | `*.push.apple.com` | TCP 443 | iPhone, iPad, Safari |

Si seuls certains navigateurs ou appareils sont autorisés dans l'organisation, seules les lignes correspondantes sont nécessaires.

### B. Flux des postes et téléphones des utilisateurs

Nécessaires pour **recevoir** les notifications (flux sortants depuis les appareils). Liste indicative, à confirmer avec la documentation des éditeurs.

| Appareil | Destination | Ports TCP |
|---|---|---|
| Chrome, Android | `fcm.googleapis.com`, `mtalk.google.com` | 443, 5228 à 5230 |
| Edge sous Windows | `*.notify.windows.com` | 443 |
| Firefox | `*.push.services.mozilla.com` | 443 |
| Appareils Apple | `*.push.apple.com` | 443, 5223 |

Les appareils doivent aussi atteindre le serveur InterTrack en HTTPS (TCP 443).

### C. Flux temporaires (installation et mises à jour)

| Source | Destination | Port | Usage |
|---|---|---|---|
| Serveur InterTrack | `repo.packagist.org`, `api.github.com`, `github.com`, `codeload.github.com` | TCP 443 | Téléchargement des bibliothèques par Composer |

**Alternative sans ces flux :** exécuter `composer install --no-dev --optimize-autoloader` sur un poste connecté, avec la même version majeure de PHP, puis copier le dossier `vendor` sur le serveur.

Les logiciels de l'étape 1 et le fichier `cacert.pem` peuvent être téléchargés depuis un autre poste puis copiés.

**Uniquement avec un certificat Let's Encrypt :** accès sortant TCP 443 vers `acme-v02.api.letsencrypt.org` et port TCP 80 du serveur ouvert depuis Internet. Un certificat fourni par l'organisation évite ces ouvertures.

### D. Données concernées

- Le **contenu** des notifications (par exemple le nom d'un agent, le lieu d'une intervention, une heure de retour ou la raison d'un refus) est **chiffré** entre le serveur et le navigateur : le service de push le transporte sans pouvoir le lire.
- Le service de push voit des données techniques : l'identifiant de l'appareil visé, l'adresse IP du serveur, l'heure et la taille de l'envoi, ainsi que l'adresse de contact technique (`VAPID_SUBJECT`).
- Le motif d'un départ n'est pas inclus dans les notifications. La raison d'un refus saisie par un chef l'est, et peut s'afficher sur un écran verrouillé.
- La base de données, les comptes et les photos restent sur le serveur.
- L'application n'accepte d'abonner un appareil qu'auprès des quatre services du tableau A.

### E. Proxy et inspection HTTPS

- Si un **proxy sortant est obligatoire**, indiquer son adresse et son port : l'application demande alors un réglage supplémentaire, non prévu dans ce guide.
- L'**inspection HTTPS** sur les flux du tableau A peut bloquer les envois si le certificat du proxy n'est pas reconnu par PHP. Prévoir de préférence une exclusion.

| Proxy obligatoire (oui/non), adresse et port | |
|---|---|
| Inspection HTTPS active sur ces flux (oui/non) | |

### F. Conséquence d'un refus

L'application reste utilisable : les alertes s'affichent à l'écran lorsqu'elle est ouverte. Seules les notifications **application fermée** sont perdues.

### G. Vérification après ouverture

Depuis le serveur, en PowerShell (`TcpTestSucceeded : True` attendu) :

```powershell
Test-NetConnection fcm.googleapis.com -Port 443
Test-NetConnection web.push.apple.com -Port 443
Test-NetConnection updates.push.services.mozilla.com -Port 443
```

Pour Edge, ainsi que pour la validation finale : dans l'application, **Notifications → Activer → Envoyer un test**.
