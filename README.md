<p align="center">
  <img src="chatx3.png" alt="ChatX3" width="120">
</p>

# ChatX3 — plugin GLPI

Qualification automatique des tickets GLPI via l'assistant **ChatX3**, spécialisé
dans l'écosystème **Sage X3**.

**Éditeur : [IntellX — intellx.chat](https://intellx.chat)** · Licence **GPL v3+** ·
GLPI **11.0+** · PHP **8.2+**

> 📦 **Installation** (client) : voir **[docs/INSTALLATION.md](docs/INSTALLATION.md)**
> — depuis le Marketplace GLPI ou par téléchargement direct.

> État : **v0.4.0** — « note interne seule ».
> À la création d'un ticket, le plugin l'enfile, puis une CronTask appelle
> ChatX3 et ajoute le résultat en **note privée** sur le ticket. Pas de réponse
> publique au demandeur dans cette version (l'API ne fournit pas de score de
> confiance).

## Fonctionnement (v1)

1. **Hook `item_add`** sur `Ticket` → insertion dans la file
   `glpi_plugin_chatx3_queue` (état `pending`). Aucun appel réseau : l'UI n'est
   pas bloquée.
2. **CronTask `chatx3`** (toutes les 5 min) → pour chaque ticket `pending` :
   question à ChatX3 (`message_content` = titre + description, `project_id` =
   dossier Sage X3 choisi), puis ajout d'une **note interne privée**
   (`ITILFollowup`, `is_private=1`) contenant la réponse rendue en HTML.
   État → `done`. Si l'analyse dépasse deux minutes, ChatX3 rend un numéro de
   suivi (`conversation_id`) : le ticket reste `pending` et sa réponse est relue
   au passage suivant.
3. **Garde-fous** : une seule ligne de file par ticket (anti-retraitement),
   3 tentatives max avant `error`, gestion du `429` (rate-limit : report sans
   consommer de tentative), tickets résolus/clos ignorés, logs GLPI standard.

> La CronTask est enregistrée en mode **externe** (frequency 5 min) : sur le VPS,
> prévoir le cron CLI GLPI (`bin/console`/`front/cron.php`) car un appel ChatX3
> peut durer jusqu'à 110 s, au-delà du `max_execution_time` du cron web interne.
> En local, utiliser le bouton **Exécuter** de l'action automatique pour tester.

## Compatibilité

- GLPI **11.0+**
- PHP **8.2+**

## Installation

Guide complet pour les administrateurs : **[docs/INSTALLATION.md](docs/INSTALLATION.md)**
(Marketplace GLPI ou téléchargement direct).

En résumé :
1. Installer depuis **Configuration → Plugins → Marketplace**, ou copier le
   dossier `chatx3/` dans `glpi/plugins/`.
2. **Installer** puis **Activer** « ChatX3 ».
3. **Configurer** pour renseigner la clé API, et vérifier que le cron GLPI tourne.

## Configuration

| Paramètre                  | Description                                                            |
|----------------------------|------------------------------------------------------------------------|
| URL de l'endpoint          | Endpoint de l'API ChatX3 (valeur par défaut pré-remplie).             |
| Clé API                    | Envoyée dans l'en-tête `x-api-key`. **Chiffrée au repos** (GLPIKey).  |
| Dossier Sage X3            | Projet ChatX3 lu pour répondre (liste rendue par l'API), ou aucun.    |
| Timeout                    | Délai max par appel HTTP (l'API rend la main en 110 s au plus).       |
| Qualifier automatiquement  | Active/désactive le traitement des nouveaux tickets.                  |
| Envoyer les pièces jointes | Fait lire à ChatX3 les fichiers du ticket. Décoché par défaut.        |
| ID utilisateur posteur     | Compte GLPI auteur de la note interne (0 = système).                  |
| Restreindre aux catégories | Si activé, seuls les tickets des catégories listées sont qualifiés.  |
| Prompt système par défaut  | Texte global ajouté en tête, si la catégorie n'a pas son propre prompt.|

La clé API est stockée chiffrée dans `glpi_configs` (contexte `plugin:chatx3`)
et n'est jamais réaffichée en clair dans le formulaire.

### Réglages par catégorie

Dans la section **Réglages par catégorie** de la page de configuration, on associe
à chaque catégorie de ticket (`ITILCategory`) un **prompt système** optionnel,
placé en tête du message envoyé à ChatX3, avant le contenu du ticket, et un
**dossier Sage X3** optionnel, à la place de celui de la configuration générale.

- **Filtre** : si « Restreindre aux catégories » est activé, seuls les tickets
  dont la catégorie est listée sont enfilés et qualifiés ; les autres sont
  ignorés dès le hook (pas d'entrée en file).
- **Prompt** : pour un ticket traité, le prompt utilisé est celui de sa
  catégorie s'il est défini, sinon le prompt système global par défaut, sinon
  aucun. Stockage dans `glpi_plugin_chatx3_categories`.

## Pièces jointes / captures d'écran

Avec l'option **Envoyer les pièces jointes à ChatX3** (décochée à l'installation :
une capture peut contenir des données sensibles), les fichiers du ticket sont lus
par ChatX3 avant qu'il réponde : captures collées dans la description et fichiers
joints, que GLPI stocke de la même façon (`Document`).

- **Formats** : PNG, JPG, GIF, WebP, PDF, DOC, DOCX, XLSX, PPT, PPTX, et textes
  (TXT, LOG, TRA, SRC, MD, CSV, JSON, XML).
- **Limites** : 5 fichiers par ticket, 10 Mo par fichier, 20 Mo en tout.
- **Laissés de côté** : les doublons et les petites images (moins de
  10 000 pixels), qui sont des logos ou des icônes de signature d'e-mail.
- **Note interne** : elle liste chaque pièce jointe, « lu par ChatX3 », « n'a pas
  pu être lu » ou « non envoyé à ChatX3 ». Le technicien sait ce qu'il doit ouvrir.
- **Option décochée, ou fichier non envoyé** : seul son nom part dans le message.

GLPI refuse par défaut quelques formats utiles à Sage X3, comme `.tra` et `.log` :
les ajouter dans **Configuration → Intitulés → Types de document**.

## Note sur l'API ChatX3

Documentation : <https://github.com/chatx3/api-chatx3>. Une question
(`POST /api-ask`) reçoit sa réponse en Markdown dans l'appel, ou un numéro de suivi
à relire (`GET /api-ask/{conversation_id}`) si l'analyse dépasse 110 s ; la liste des
dossiers vient de `GET /api-ask/projects`. L'API ne fournit pas encore de score de
confiance : la réponse publique conditionnelle au demandeur est donc prévue pour une
version ultérieure.

## Éditeur

**IntellX** — <https://intellx.chat>

## Licence

**GPL v3+** — voir [LICENSE](LICENSE).
