<div align="center">

<img src="public/favicon-192.png" width="88" alt="Logo InterTrack">

# InterTrack

**Qui est parti, où et jusqu'à quand.**

Application de gestion des interventions et des sorties du personnel,<br>
organisée par département, services, sections et cellules.

![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8%2B-4479A1?logo=mysql&logoColor=white)
![Web Push](https://img.shields.io/badge/Web%20Push-activ%C3%A9-0E9F8A)
![Interface](https://img.shields.io/badge/Interface-fran%C3%A7ais-FF6A3D)

[Fonctionnalités](#-fonctionnalités) · [Rôles](#-rôles-et-règles) · [Installation](#-installation-développement) · [Production](#-mise-en-production)

<img src="docs/screenshots/tableau-de-bord.png" width="900" alt="Tableau de bord d'un chef de service">

</div>

---

## ✨ Fonctionnalités

| | |
|---|---|
| 🧭 **Présence en direct** | Qui est présent, dehors ou en retard, par section, avec compte à rebours |
| 🚀 **Départ en quelques clics** | Motifs suggérés, lieux récents, « Refaire mon dernier départ » |
| ✅ **Validation** | Les sorties personnelles sont approuvées par un chef, ainsi que leurs prolongations |
| 📝 **Demandes de congé** | La feuille A4 en ligne, signée à l'écran ; les chefs la reçoivent, la visualisent et la téléchargent en PDF |
| 🕗 **Horaires de travail** | Pause, week-end, jours fériés et horaire d'été pris en compte |
| 🔔 **Notifications** | Dans l'application et en push, même application fermée |
| 📊 **Statistiques** | Par service, section, jour, personne et heure |
| 🌙 **Mode sombre** | Suit l'appareil ou le choix de l'utilisateur |
| 📱 **Mobile** | Interface adaptée, installable sur l'écran d'accueil |
| 🛡️ **Double authentification** | Au choix de chacun, par QR code, avec codes de secours |
| 🔒 **Confidentialité** | Le motif d'une sortie personnelle est réservé à l'intéressé et à ses chefs |

## 🖼️ Aperçu

<table>
  <tr>
    <td width="50%"><img src="docs/screenshots/connexion.png" alt="Page de connexion"><p align="center"><sub>Connexion</sub></p></td>
    <td width="50%"><img src="docs/screenshots/nouveau-depart.png" alt="Fenêtre de nouveau départ"><p align="center"><sub>Signaler un départ</sub></p></td>
  </tr>
  <tr>
    <td><img src="docs/screenshots/statistiques.png" alt="Statistiques"><p align="center"><sub>Statistiques des chefs</sub></p></td>
    <td><img src="docs/screenshots/mode-sombre.png" alt="Mode sombre"><p align="center"><sub>Mode sombre</sub></p></td>
  </tr>
</table>

<p align="center">
  <img src="docs/screenshots/mobile.png" width="260" alt="Version mobile">
  &nbsp;&nbsp;
  <img src="docs/screenshots/mobile-sombre.png" width="260" alt="Version mobile en mode sombre">
</p>

<sub>Les noms et les données des captures sont fictifs.</sub>

## 👥 Rôles et règles

```text
Département          chef de département
 ├── Service         chef de service
 │    └── Section    chef de section
 │         └──       agents
 └── Cellule         responsable de cellule
      └──            agents
```

| Rôle | Signale ses départs | Valide | Voit | Statistiques |
|---|:---:|:---:|---|---|
| Administrateur | — | — | Structure, comptes, horaires | — |
| Chef de département | — | ✅ (responsables de cellule) | Tous les services et cellules de son département | Département, par service ou cellule, puis section |
| Chef de service | — | ✅ | Son service | Son service |
| Chef de section | ✅ | ✅ (ses agents) | Son service | Sa section |
| Responsable de cellule | ✅ | ✅ (ses agents) | Sa cellule | Sa cellule |
| Agent | ✅ | — | Son service ou sa cellule | — |

### Départs

- **Professionnel :** visible immédiatement ; les chefs sont alertés.
- **Personnel :** validé par le chef de section (pour ses agents) ou le chef de service ; dans une cellule, par le responsable pour ses agents et par le chef de département pour le responsable. Les collègues voient seulement « Personnel ».
- Une demande en attente ou refusée n'est pas visible par les collègues.
- **Prolongation** (+30 min, +1 h, +2 h) : immédiate pour un départ professionnel, soumise à validation pour un départ personnel.
- **Retour :** confirmé par l'intéressé, ou saisi par son chef (son nom reste dans l'historique).

### Intérim

Pour une absence ou un congé, depuis le menu **Intérim** :

| Chef absent | Qui assure | Désigné par |
|---|---|---|
| Chef de section | Un agent de sa section | Lui-même ou le chef de département |
| Chef de service | Un chef de section du service | Lui-même ou le chef de département |
| Responsable de cellule | Le chef de département, directement | Rien à désigner |

L'intérimaire valide les demandes pendant la période indiquée, et le chef garde ses droits. Quand le chef de service est remplacé ou absent des comptes, le chef de département peut aussi valider les départs des chefs de section.

### Demandes de congé

L'agent, le chef de section ou le responsable remplit la feuille de demande (civilité, dates, signature dessinée à l'écran). Les jours ouvrables, les jours fériés inclus et la date de reprise sont calculés par l'application d'après les horaires et les jours fériés de l'administrateur.

La demande arrive chez les personnes dont l'auteur dépend, comme pour les départs : chef de section ou responsable de cellule, chef de service, chef de département pour un responsable, et l'intérimaire pour la durée de son intérim. Elles la **visualisent** à l'écran et la **téléchargent en PDF** (une page A4). L'auteur voit quand elle a été consultée et peut la retirer tant que personne ne l'a ouverte.

L'en-tête de l'établissement est facultatif : déposez une image PNG dans `storage/app/leave/header.png` (hors dépôt). Les mentions imprimées se règlent dans `.env` :

```ini
LEAVE_CITY="Ville"
LEAVE_EMPLOYER="Nom de l'établissement"
LEAVE_DIRECTOR="Direction Générale"
```

### Horaires de travail

- Du dimanche au jeudi, de 8h00 à 16h45, avec une pause de 12h00 à 14h00.
- L'administrateur peut modifier cet horaire, ajouter des périodes (été) et saisir les jours fériés.
- Les départs ne sont possibles que pendant la journée, avec retour le jour même.
- Les retards et le temps à l'extérieur ne comptent que les heures de travail.
- Retour oublié : clôture automatique 30 minutes après la fin de journée, avec la mention **« Retour non confirmé »**, corrigeable par le chef.
- Demande personnelle restée sans réponse à la fin de la journée : annulée.

## 🛡️ Sécurité

- Mot de passe : 10 caractères minimum, lettres et chiffres, mots courants et nom de l'utilisateur refusés.
- Un mot de passe provisoire (attribué par l'administrateur) ou trop faible doit être remplacé à la connexion.
- Changer ou réinitialiser un mot de passe ferme les autres sessions et annule « Rester connecté ».
- Connexion limitée par compte (5 essais) et par adresse (25 essais en 10 minutes).
- **Double authentification (MFA)** : activée depuis « Mon compte et sécurité » (icône clé), avec Google Authenticator, Microsoft Authenticator ou toute application TOTP. 8 codes de secours.
- L'administrateur peut **réinitialiser le MFA** d'un compte (fiche du compte). Si l'administrateur lui-même a perdu son téléphone : `php artisan mfa:reset admin`.
- **Journal** des connexions et des actions sensibles (menu administrateur), conservé un an.
- En-têtes de sécurité (CSP, HSTS en HTTPS, anti-intégration, referrer).

L'horloge du serveur doit être synchronisée (NTP), sinon les codes sont refusés.
La clé `APP_KEY` chiffre les secrets MFA : sauvegardez-la et ne la changez pas.

## 🔑 Connexion avec l'annuaire (LDAP / Active Directory)

Facultatif. Une fois activé, les utilisateurs se connectent avec leur identifiant et leur mot de passe Windows. Les comptes restent créés par l'administrateur (rôle et affectation), qui retrouve les personnes par une recherche dans l'annuaire. **Les administrateurs gardent un mot de passe local**, pour ne pas être bloqués si l'annuaire tombe.

1. Activer l'extension PHP `ldap` (`extension=ldap` dans `php.ini`).
2. Enregistrer le certificat de l'autorité qui signe les contrôleurs de domaine, au format PEM, dans `storage/app/ldap/ca.pem`.
3. Renseigner `.env` avec un compte de service en lecture seule :

```ini
LDAP_ENABLED=true
LDAP_HOSTS="ldaps://dc01.exemple.local:636 ldaps://dc02.exemple.local:636"
LDAP_BASE_DN="DC=exemple,DC=local"
LDAP_BIND_DN="CN=intertrack,OU=Services,DC=exemple,DC=local"
LDAP_BIND_PASSWORD="..."
```

4. Puis `php artisan config:clear` (ou `config:cache` en production).

`LDAP_BASE_DN` fixe le périmètre : en visant une unité d'organisation (`OU=Utilisateurs,DC=exemple,DC=local`), seules les personnes rangées dedans apparaissent dans la recherche et peuvent se connecter.

À la création, l'administrateur choisit pour chaque compte : **annuaire** (par défaut) ou **mot de passe InterTrack** (personne absente de l'annuaire, comme un prestataire). Dans ce second cas, l'annuaire n'est jamais sollicité pour cette personne.

L'identifiant d'un compte InterTrack doit être le `sAMAccountName` de la personne. Seul LDAPS est accepté et le certificat est toujours vérifié. Un compte désactivé dans l'annuaire est déconnecté dans le quart d'heure.

## 📄 Fiche d'autorisation d'absence

Quand un chef approuve un départ personnel, il peut télécharger la **fiche d'autorisation d'absence** (PDF, deux exemplaires sur une page A4, sur le modèle du Département administratif) : nom, qualité, heures de départ et de retour, lieu; les trois visas restent vierges. Le chef qui a approuvé peut **signer la fiche** (dessin à l'écran, ou sa dernière signature) et **déplacer la signature où il veut** sur le document, avec un réglage de taille : elle se répète sur les deux exemplaires et figure ensuite dans le PDF de tous ceux qui y ont droit. Le bouton apparaît à l'approbation, dans « Mes dernières décisions », dans l'historique et sur l'accueil de l'agent. L'en-tête se place dans `storage\app\leave\absence-header.png` (ou `LEAVE_ABSENCE_HEADER`) ; à défaut, celui de la demande de congé est repris.

La **signature** se règle une fois dans « Mon compte » (importer une image PNG/JPG, dont le fond blanc est retiré, ou dessiner) : elle est proposée à chaque approbation. L'administrateur peut donner à chaque personne un **titre ou une fonction** (« Admin DB », « Ingénieur Innovation et IA »…), imprimé à la ligne « en qualité de » de la fiche ; sans titre, la fiche indique le rôle et l'unité.

## 🌙 Ouverture de session hors des heures de travail

Après les heures ou pendant le week-end, les sessions sont désactivées. Un agent, un chef de section ou un responsable de cellule dépose une demande : jour, motif, personnes concernées, et **les heures de chacun**. Ses chefs la voient (regroupée par jour) mais n'ont rien à valider : **à l'heure limite, un courriel part tout seul** vers la **DSI-Système** (nom réglable avec `ACCESS_TEAM`), avec toutes les personnes et leurs heures, le motif restant interne.

- **Soir de semaine** : demande au plus tard le jour même à 15 h, et le début ne peut pas précéder la fin du travail ce jour-là.
- **Week-end ou jour férié** : au plus tard à 15 h le dernier jour travaillé qui précède (le jeudi). Le courriel de ce jour-là regroupe le vendredi et le samedi.
- Un agent demande pour lui ; un chef de section ou un responsable peut ajouter son équipe.
- Une demande peut être retirée tant que le courriel n'est pas parti.
- Réglages : `ACCESS_CUTOFF` (heure limite, `15:00` par défaut), `ACCESS_MAIL_TO` (adresses de la DSI-Système, séparées par des virgules) et les variables `MAIL_*` habituelles. L'envoi est fait par la tâche planifiée (`schedule:run`, chaque minute) ; `php artisan sessions:send --force` l'exécute tout de suite, pour un essai.

## 🛠️ Installation (développement)

**Prérequis :** PHP 8.3+ (`pdo_mysql`, `gd`, `openssl`, `curl`, `mbstring`), Composer, MySQL 8+.

```bash
git clone https://github.com/Alamaba/InterTrack.git
cd InterTrack
composer install
cp .env.example .env
php artisan key:generate
```

Créez la base MySQL, renseignez `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` dans `.env`, puis :

```bash
php artisan webpush:vapid           # clés des notifications push
php artisan migrate --seed          # crée le compte administrateur
php artisan serve --port=8010
```

Ouvrez <http://localhost:8010>.

### Sous Windows

PHP a besoin de la variable `OPENSSL_CONF` (par exemple `C:\php\extras\ssl\openssl.cnf`) pour les notifications push.
Le script `demarrer.bat` la définit, puis lance l'application et la surveillance des retards. Adaptez le chemin si PHP est installé ailleurs.

### Données de démonstration

> ⚠️ Réservées au développement. Les mots de passe ci-dessous sont publics et doivent être remplacés dès la première connexion.

```bash
php artisan db:seed --class=DemoSeeder             # structure et comptes d'exemple
php artisan db:seed --class=HistorySeeder          # historique pour remplir les graphiques
php artisan db:seed --class=HistoryCleanupSeeder   # retire uniquement cet historique
```

| Identifiant | Rôle | Mot de passe |
|---|---|---|
| `admin` | Administrateur | `admin12345` |
| `chef.dep` | Chef de département | `demo12345` |
| `chef.info` | Chef de service | `demo12345` |
| `chef.reseau`, `chef.support` | Chefs de section | `demo12345` |
| `ali`, `fatouma`, `idris`, `hodan` | Agents | `demo12345` |

Repartir d'une base vide (**efface toutes les données**) : `php artisan migrate:fresh --seed`

## 🔔 Notifications push

Chaque utilisateur les active sur chaque appareil : page **Notifications**, bouton **Activer**, puis **Envoyer un test**.

- HTTPS obligatoire en production (seul `localhost` s'en passe).
- Le serveur doit pouvoir joindre les services de push en HTTPS.
- Les retards sont détectés application fermée grâce au planificateur : `php artisan schedule:work` en développement.
- iPhone (iOS 16.4 ou plus) : ajouter d'abord l'application à l'écran d'accueil.

## 🚢 Mise en production

Guide complet pour **Windows Server avec IIS**, avec l'annexe réseau destinée au service sécurité : **[DEPLOIEMENT.md](DEPLOIEMENT.md)**.

Points indispensables :

- [ ] `APP_ENV=production` et `APP_DEBUG=false`
- [ ] Mot de passe `admin` changé, aucune donnée de démonstration
- [ ] Utilisateur MySQL dédié
- [ ] HTTPS et `SESSION_SECURE_COOKIE=true`
- [ ] Adresse de contact réelle dans `VAPID_SUBJECT`
- [ ] `php artisan schedule:run` planifié chaque minute

## 🧪 Tests

```bash
php artisan test
```

Les tests couvrent notamment les droits de validation, la confidentialité des motifs, les horaires de travail, les notifications et les statistiques.

## 🧱 Technique

| | |
|---|---|
| **Serveur** | Laravel 13, MySQL |
| **Interface** | Blade, CSS et JavaScript sans étape de compilation |
| **Push** | `laravel-notification-channels/webpush` et service worker |

```text
app/Support/WorkCalendar.php   horaires et calcul du temps travaillé
app/Support/Alerts.php         qui prévenir, retards et oublis de retour
app/Models/Departure.php       règles de visibilité et de validation
public/css/app.css             thème clair, sombre et animations
```
