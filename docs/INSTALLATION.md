# ChatX3 pour GLPI — Guide d'installation

> Qualification automatique des tickets GLPI via l'assistant **ChatX3**,
> spécialisé Sage X3. Propulsé par **IntellX** — <https://intellx.chat>

Ce guide s'adresse à l'administrateur GLPI du client. Deux méthodes
d'installation sont proposées : depuis le **Marketplace** intégré à GLPI, ou par
**téléchargement direct**.

---

## 1. Prérequis

| Élément | Exigence |
|---|---|
| GLPI | **11.0** ou supérieur |
| PHP | **8.2** ou supérieur |
| Base de données | MariaDB / MySQL (celle de GLPI) |
| Tâches automatiques | Le **cron de GLPI** doit être actif (voir §5) |
| Accès réseau | Le serveur GLPI doit pouvoir joindre l'API ChatX3 en HTTPS |
| Clé API ChatX3 | Celle du compte ChatX3 utilisé par GLPI (dans ChatX3 : **Gestion des utilisateurs → Clé API**) |

---

## 2. Méthode A — Installation depuis le Marketplace GLPI (recommandée)

1. Connectez-vous à GLPI avec un compte **Super-Admin**.
2. Allez dans **Configuration → Plugins**, puis ouvrez l'onglet **Marketplace**.
3. Recherchez **« ChatX3 »**.
4. Cliquez sur **Installer** (téléchargement automatique), puis sur **Activer**.
5. Passez à la **configuration** (§4).

> Les mises à jour suivantes se font d'un clic depuis le Marketplace.

---

## 3. Méthode B — Installation par téléchargement direct

1. Téléchargez la dernière archive **`chatx3-x.y.z.tar.gz`** depuis la page des
   versions :
   - **Dernière version** : <https://github.com/chatx3/glpi-chatx3/releases/latest>
   - Toutes les versions : <https://github.com/chatx3/glpi-chatx3/releases>

   (sous **Assets**, fichier `chatx3-x.y.z.tar.gz`).
2. Décompressez-la. Vous obtenez un dossier nommé exactement **`chatx3`**.
3. Copiez ce dossier dans le répertoire **`plugins/`** de votre GLPI :
   ```
   <racine_glpi>/plugins/chatx3/
   ```
   (Vérifiez que le chemin est bien `plugins/chatx3/setup.php`.)
4. Ajustez si besoin les droits pour l'utilisateur du serveur web :
   ```bash
   chown -R www-data:www-data <racine_glpi>/plugins/chatx3
   ```
5. Dans GLPI : **Configuration → Plugins** → **Installer** puis **Activer**
   « ChatX3 ».
6. Passez à la **configuration** (§4).

> Mise à jour manuelle : remplacez le dossier `chatx3/` par la nouvelle version,
> puis cliquez sur **Mettre à jour** et **Activer** dans la page Plugins. Vos réglages
> sont conservés.
>
> **Depuis la version 0.2.0 ou plus ancienne** : l'ancienne adresse de l'API est
> arrêtée. La mise à jour pose la nouvelle ; il reste à choisir le **dossier Sage X3**
> (§4).

---

## 4. Configuration

1. **Configuration → Plugins → ChatX3 → Configurer** (icône clé à molette).
2. Renseignez :
   - **Clé API** : votre clé ChatX3 (stockée **chiffrée**, jamais réaffichée).
   - **URL de l'endpoint** : pré-remplie, à ne modifier que sur indication d'IntellX.
   - **Dossier Sage X3** : enregistrez d'abord la clé, la liste des projets de votre
     compte ChatX3 s'affiche alors. ChatX3 lit ce dossier pour répondre, avec les
     droits de l'utilisateur Sage X3 associé au compte. « Aucun » : réponse avec la
     documentation seule.
   - **Délai d'expiration** : laisser la valeur par défaut (un appel dure jusqu'à
     110 s ; une analyse plus longue est relue au passage suivant).
   - **Qualifier automatiquement les nouveaux tickets** : activé.
   - **Envoyer les pièces jointes à ChatX3** : décoché au départ. Cochez-le pour que
     ChatX3 lise les captures d'écran, PDF, fichiers Office et textes du ticket.
     Ces fichiers sortent alors de votre GLPI : à décider selon vos règles de
     confidentialité.
   - **ID de l'utilisateur posteur** *(optionnel)* : compte GLPI auteur des notes
     (0 = système).
3. *(Optionnel)* **Restreindre aux catégories** : n'activer la qualification que
   pour certaines catégories de tickets.
4. *(Optionnel)* **Réglages par catégorie** : associer à une catégorie un prompt
   système (consignes données à ChatX3, placées avant le contenu du ticket) et un
   dossier Sage X3 différent du réglage général.
5. **Enregistrer**.

---

## 5. Activation du cron (important)

La qualification est faite par une **tâche automatique** (toutes les 5 minutes
par défaut). Elle nécessite que le cron de GLPI s'exécute.

- **Cron système (recommandé)** : une ligne de crontab appelle le cron GLPI, ex.
  ```cron
  */2 * * * * www-data /usr/bin/php <racine_glpi>/front/cron.php
  ```
  C'est la méthode conseillée car un appel ChatX3 peut durer jusqu'à 110 s.
- **Vérification / lancement manuel** : **Configuration → Actions automatiques →
  `chatx3`** → bouton **Exécuter**.

Vous pouvez ajuster la fréquence de la tâche `chatx3` dans **Actions
automatiques**.

---

## 6. Résultat attendu

À la création (ou à la mise à jour de la catégorie) d'un ticket éligible, le
plugin l'enfile. Au passage suivant du cron, ChatX3 est interrogé et une **note
interne privée** « Qualification automatique — ChatX3 » est ajoutée au ticket,
visible par les techniciens uniquement.

Si l'analyse est longue, la note arrive au passage suivant. En cas d'échec, le
plugin réessaie trois fois ; la cause est dans le journal `chatx3.log`
(**Administration → Journaux**). ChatX3 n'écrit jamais dans Sage X3 depuis GLPI.

La note se termine par la liste des pièces jointes : lues par ChatX3, illisibles ou
non envoyées. Limites : 5 fichiers par ticket, 10 Mo par fichier, 20 Mo en tout ; les
petits logos de signature sont ignorés. Pour joindre des traces Sage X3 (`.tra`,
`.log`), ajoutez ces types dans **Configuration → Intitulés → Types de document**.

---

## 7. Désinstallation

**Configuration → Plugins → ChatX3** : **Désactiver** puis **Désinstaller**.
Les tables et la configuration du plugin sont supprimées. Les notes déjà
ajoutées aux tickets sont conservées.

---

## 8. Support

- Éditeur : **IntellX** — <https://intellx.chat>
- Dépôt & documentation : <https://github.com/chatx3/glpi-chatx3>
- Signaler un problème : <https://github.com/chatx3/glpi-chatx3/issues>

Licence **GPL v3+**.
