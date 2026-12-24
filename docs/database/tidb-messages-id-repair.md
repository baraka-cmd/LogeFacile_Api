# Réparer l'identifiant auto-incrémenté de la messagerie TiDB

## Symptôme en production

L'envoi d'un message échoue avec :

`SQLSTATE[HY000]: General error: 1364 Field 'id' doesn't have a default value`

La trace peut pointer vers `MessageService.php` au moment de `$conversation->messages()->create(...)`.

Le code Laravel laisse normalement la base générer la clé primaire numérique `messages.id`. La migration de création de la messagerie déclare `id` en auto-incrément. Toutefois, elle utilise `CREATE TABLE IF NOT EXISTS` dans le script SQL TiDB : si une table `messages` existait déjà, TiDB ne la remplace pas et ne corrige pas ses colonnes. La table existante peut donc avoir un `id` sans attribut `AUTO_INCREMENT`.

## 1. Diagnostic obligatoire

Dans la console SQL de la base TiDB de production, exécuter :

```sql
SHOW CREATE TABLE messages;
SHOW COLUMNS FROM messages;
SHOW INDEX FROM messages;
```

Vérifier que :

- `id` est la clé primaire numérique de la table ;
- la définition de `id` contient `AUTO_INCREMENT` ;
- la table conserve ses données et ses index existants.

Ne pas appliquer la correction à l'aveugle si `id` n'est pas un entier compatible ou si la clé primaire est différente. Dans ce cas, transmettre le résultat de `SHOW CREATE TABLE messages` pour établir une correction adaptée.

## 2. Sauvegarde

Effectuer une sauvegarde de la base ou, au minimum, exporter la table `messages` avant toute modification de schéma. Ne supprimer ni ne recréer la table : elle peut contenir des conversations et des messages déjà enregistrés.

## 3. Correction si id est BIGINT UNSIGNED et clé primaire

Si le diagnostic confirme que `id` est déjà un `BIGINT UNSIGNED NOT NULL` et la clé primaire, mais sans `AUTO_INCREMENT`, exécuter une seule fois :

```sql
ALTER TABLE messages
  MODIFY COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT;
```

Si `SHOW CREATE TABLE` indique un autre type entier compatible, adapter le type dans le `MODIFY COLUMN` pour conserver exactement le type signé/non signé existant. Ne pas modifier les autres colonnes ou index.

Si `id` contient déjà `AUTO_INCREMENT`, ne pas exécuter cet ALTER : rechercher alors une autre cause avec le schéma exact et le commit réellement déployé.

## 4. Vérification après correction

```sql
SHOW CREATE TABLE messages;
SHOW COLUMNS FROM messages;
```

La définition de la colonne `id` doit maintenant indiquer `auto_increment`. Vérifier également que la clé primaire et les index précédents sont toujours présents.

Effectuer ensuite un test d'envoi depuis un compte propriétaire ou locataire de test. Confirmer :

1. la réponse API de création du message (HTTP 201 attendu) ;
2. la présence d'une nouvelle ligne dans `messages` ;
3. la mise à jour de `conversations.last_message_id` et `last_message_at` ;
4. la réception/consultation du message par l'autre participant ;
5. l'absence de doublon lors d'une nouvelle tentative avec la même clé d'idempotence.

## 5. Pourquoi modifier la base et pas ajouter un id dans le contrôleur ?

`messages.id` est une clé primaire numérique utilisée par Eloquent, les relations et le curseur de pagination. Générer un identifiant à la main dans le contrôleur ou dans `MessageService` (par exemple avec `MAX(id) + 1`) créerait un risque de collision lors de deux envois simultanés et ne corrigerait pas la structure de la base.

La correction correcte est de rétablir l'auto-incrémentation de la clé primaire dans TiDB. Le code métier d'envoi et les identifiants UUID publics restent inchangés.

## 6. Relation avec le script initial

Le script complet de création est `docs/database/tidb-private-messaging.sql`. Il définit bien `id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` pour une table créée à neuf. Mais `CREATE TABLE IF NOT EXISTS messages` ne modifie pas une table préexistante. Ce guide traite précisément ce cas de dérive de schéma.

**Ne pas lancer une reconstruction de la table et ne pas supprimer les messages existants.**
