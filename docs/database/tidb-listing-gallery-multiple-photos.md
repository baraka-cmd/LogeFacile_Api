# Alignement TiDB — galerie photos des annonces

La galerie LogeFacile accepte jusqu'à 8 photos par annonce. La migration
`2026_12_16_101000_add_listing_types_and_multiple_images.php` prévoit déjà
la structure SQL correspondante. Si les migrations ne sont pas exécutées
automatiquement sur TiDB Cloud, vérifier/appliquer manuellement les opérations
ci-dessous avant de tester les téléversements multiples.

## 1. Inspecter la structure actuelle

```sql
SHOW COLUMNS FROM annonce_images;
SHOW INDEX FROM annonce_images;
```

## 2. Ajouter la colonne de position si elle est absente

Exécuter uniquement si `SHOW COLUMNS` ne retourne pas la colonne `position` :

```sql
ALTER TABLE annonce_images
    ADD COLUMN position SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER annonce_id;
```

## 3. Retirer l'ancien index unique sur annonce_id

Si `SHOW INDEX` révèle un index UNIQUE composé uniquement de `annonce_id`
(par exemple `annonce_images_annonce_id_unique`), le retirer :

```sql
ALTER TABLE annonce_images
    DROP INDEX annonce_images_annonce_id_unique;
```

Si le nom de l'index est différent, utiliser exactement le nom retourné par
`SHOW INDEX`. Ne pas supprimer un index non unique ni une clé étrangère.

## 4. Garantir l'unicité de la position par annonce

Si l'index composite n'existe pas déjà :

```sql
ALTER TABLE annonce_images
    ADD UNIQUE INDEX annonce_images_listing_position_unique (annonce_id, position);
```

## 5. Vérifier

```sql
SHOW COLUMNS FROM annonce_images;
SHOW INDEX FROM annonce_images;
```

Résultat attendu : la colonne `position` existe, il n'y a plus d'index UNIQUE
sur `annonce_id` seul, et l'index UNIQUE composite
`(annonce_id, position)` est présent.

**Précautions :** faire une sauvegarde avant les changements. Les étapes 2 à 4
sont conditionnelles : ne pas réexécuter une opération si la colonne ou l'index
correspondant existe déjà. Cette mise à niveau conserve les lignes photo déjà
enregistrées ; elle ne supprime aucune image.
