# Changelog

Toutes les évolutions notables de ce plugin sont consignées ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le
projet adopte le [versionnage sémantique](https://semver.org/lang/fr/).

## [0.4.1] - 2027-01-01

### Corrigé
- **Clé API absente** : les tickets créés avant l'enregistrement de la clé étaient
  abandonnés après trois passages de la tâche planifiée. Ils attendent maintenant en
  file et sont analysés dès que la clé est enregistrée.
- Les titres de la note ne sont plus précédés d'un « ¶ ». Le sommaire ajouté par GLPI
  en tête de note disparaît aussi : la réponse se lit tout de suite.
- La liste des pièces jointes nomme clairement chaque type de fichier (« PowerPoint »,
  « ZIP », « XML ») au lieu d'un code technique.

## [0.4.0] - 2026-12-28

### Ajouté
- **Pièces jointes** : ChatX3 lit les fichiers du ticket avant de répondre, captures
  d'écran collées dans la description comprises. Images, PDF, Office et textes ;
  5 fichiers par ticket, 10 Mo par fichier, 20 Mo en tout. À activer dans la
  configuration (**Envoyer les pièces jointes à ChatX3**), décoché par défaut.
- La note interne dit, pour chaque pièce jointe, si ChatX3 l'a lue.

### Modifié
- Les petits logos de signature d'e-mail ne sont plus cités à ChatX3.

## [0.3.0] - 2026-12-28

### Ajouté
- **Dossier Sage X3** : le projet ChatX3 utilisé pour répondre se choisit dans la
  configuration (liste lue dans votre compte ChatX3) ; une catégorie peut en
  choisir un autre. Sans choix, ChatX3 répond avec sa documentation seule.
- **Réponses longues** : quand l'analyse dure plus de deux minutes, le ticket reste
  en file et sa note est ajoutée au passage suivant de la tâche planifiée, sans
  nouvelle question ni nouveau crédit.
- La page de configuration indique si ChatX3 répond, et sinon pourquoi.

### Modifié
- **Nouvelle adresse de l'API** (`https://app.chatx3.com/functions/v1/api-ask`).
  L'ancienne est arrêtée : la mise à jour la remplace d'elle-même. La clé API ne
  change pas.

### Corrigé
- Une coupure réseau ou un délai dépassé interrompait la tâche planifiée sous
  GLPI 11 (fonction de journal supprimée). Les erreurs vont maintenant dans
  `chatx3.log`.

## [0.2.0] - 2026-07-01

### Ajouté
- Réglage **« Fréquence de traitement (minutes) »** dans la page de
  configuration : contrôle la cadence d'appel à ChatX3 et met à jour
  automatiquement la tâche planifiée à l'enregistrement.

## [0.1.0] - 2026-06-27

### Ajouté
- Configuration de la connexion à l'API ChatX3 (endpoint, clé API **chiffrée**
  au repos, délai d'expiration).
- Qualification automatique des tickets : hook à la création + à la modification
  (`item_add` / `item_update`), file d'attente et tâche planifiée (CronTask)
  appelant ChatX3, puis ajout d'une **note interne privée**.
- **Filtre par catégorie** : restriction de la qualification aux catégories
  sélectionnées.
- **Prompt système par catégorie** (+ prompt global par défaut) placé en tête du
  contenu envoyé à ChatX3.
- Inventaire des **pièces jointes** (déduplication, tri images / documents),
  résumé dans la note, et point d'extension prêt pour l'envoi des images dès que
  l'API ChatX3 acceptera les fichiers.
- **Filet de rattrapage** : le cron récupère les tickets éligibles qu'aucun hook
  n'a captés (orphelins, imports, tickets antérieurs à l'activation).
- Garde-fous : anti-retraitement, verrou de concurrence, gestion du rate-limit
  (HTTP 429), nouvelles tentatives, délai d'expiration, journaux GLPI.
- Traductions **français** et anglais.
