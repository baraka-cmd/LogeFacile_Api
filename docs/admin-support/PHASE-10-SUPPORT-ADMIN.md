# Phase 10 — Centre de support administratif LogeFacile

## Décisions d'architecture

- Le support continue d'utiliser exclusivement `SupportTicket` et `TicketMessage`.
- L'administration est une extension du domaine support existant ; aucun modèle `AdminSupportTicket` ou `AdminTicketMessage` n'est créé.
- `order_id` est conservé uniquement pour compatibilité avec les anciennes données. Il n'est plus accepté à la création d'un ticket LogeFacile et n'est plus chargé dans les réponses du support.
- `annonce_id` reste facultatif. `visit_id` est également facultatif et doit référencer une visite à laquelle l'utilisateur authentifié participe comme locataire ou propriétaire.
- Les réponses d'agents sont publiques. Les notes internes ne sont pas implémentées dans cette livraison ; aucun champ de visibilité ambigu n'est introduit.
- Une conversation privée locataire-propriétaire reste un domaine indépendant et n'utilise jamais `TicketMessage`.

## API administrative

Toutes les routes sont protégées par l'authentification Sanctum et le middleware `admin.panel`.

| Méthode | Route | Permission |
|---|---|---|
| GET | `/api/v1/admin/support/tickets/stats` | `admin.support.view` |
| GET | `/api/v1/admin/support/agents` | `admin.support.view` |
| GET | `/api/v1/admin/support/tickets` | `admin.support.view` |
| GET | `/api/v1/admin/support/tickets/{ticket}` | `admin.support.view` |
| POST | `/api/v1/admin/support/tickets/{ticket}/assign` | `admin.support.assign` ou `admin.support.manage` |
| PATCH | `/api/v1/admin/support/tickets/{ticket}/priority` | `admin.support.change_priority` ou `admin.support.manage` |
| PATCH | `/api/v1/admin/support/tickets/{ticket}/status` | `admin.support.manage` |
| POST | `/api/v1/admin/support/tickets/{ticket}/messages` | `admin.support.reply` |
| GET | `/api/v1/admin/support/tickets/{ticket}/attachment` | `admin.support.view_attachments` ou `admin.support.manage` |
| GET | `/api/v1/admin/support/tickets/{ticket}/messages/{message}/attachment` | `admin.support.view_attachments` ou `admin.support.manage` |

Les permissions `admin.support.view_sensitive_data` et `admin.support.view_attachments` contrôlent séparément l'accès aux coordonnées personnelles et aux fichiers privés. Les administrateurs système conservent leur accès global selon le middleware existant.

## Filtres et indicateurs

La liste est paginée côté serveur. Les paramètres supportés sont : `search`, `status`, `priority`, `category`, `assigned_to`, `unassigned_only`, `urgent_only`, `unread_only`, `date_from`, `date_to`, `page` et `per_page`.

Le filtre urgent est indépendant du statut et inclut donc également les tickets urgents résolus ou fermés. Les statistiques comptent les statuts séparément de la priorité.

## Workflow

Transitions contrôlées par `SupportTicketWorkflowService` et verrouillage de la ligne pendant les opérations :

- `open` → `in_progress`, `waiting_user`, `pending`, `resolved`, `closed`
- `pending` → `open`, `in_progress`, `waiting_user`, `resolved`, `closed`
- `in_progress` → `waiting_user`, `pending`, `resolved`, `closed`
- `waiting_user` → `in_progress`, `resolved`, `closed`
- `resolved` → `reopened`, `closed`
- `closed` → `reopened`
- `reopened` → `in_progress`, `waiting_user`, `resolved`, `closed`

La fermeture administrative suit une résolution : les tickets actifs doivent d'abord être marqués comme résolus. La réouverture exige un motif. Un ticket résolu ou fermé doit être rouvert avant réaffectation ou réponse administrative. Un ticket `fraud_suspicion` conserve obligatoirement la priorité `urgent`.

## Traçabilité et notifications

Les affectations, changements de priorité, transitions, réponses et téléchargements de pièces jointes sont consignés dans `admin_logs`, avec `target_type = SupportTicket::class` et l'identifiant du ticket.

Le moteur `NotificationService` existant est réutilisé pour :
- notifier le demandeur d'une réponse publique ;
- notifier le demandeur des changements d'état pertinents ;
- notifier l'agent affecté lorsqu'un demandeur répond ;
- notifier les agents de support autorisés lorsqu'un ticket urgent est créé et reste non affecté.

Les notifications sont créées après l'enregistrement métier ; elles ne remplacent jamais le ticket comme source de vérité.

## Pièces jointes et confidentialité

Les fichiers restent sur le disque privé `local`, avec noms UUID et validation image/MIME/extension/taille conforme au support utilisateur existant. Les téléchargements administratifs exigent une permission dédiée et sont audités. Les coordonnées e-mail/téléphone ne sont retournées qu'avec `admin.support.view_sensitive_data` ou l'accès administrateur système.

## Migration et validation

La migration `2026_12_19_160000_complete_admin_support_workflow` :
- ajoute `assigned_at` ;
- ajoute le lien facultatif `visit_id` avec suppression en cascade logique (`nullOnDelete`) ;
- élargit le statut vers une chaîne bornée pour prendre en charge `in_progress` et `waiting_user` sans convertir les anciens états ;
- enregistre les permissions administratives complémentaires.

Commandes de validation :

```bash
php artisan migrate:fresh --seed
php artisan test --compact
php artisan route:list --path=api/v1/admin/support
```

La suite `AdminSupportInboxTest` couvre notamment les filtres urgents indépendants du statut, l'affectation, la priorité fraude, les transitions, la confidentialité des coordonnées, les permissions de réponse et de pièces jointes, les notifications et l'historique.
