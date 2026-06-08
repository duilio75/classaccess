# Class Access

A custom Drupal module that provides a simple, flexible interface to the
[ACL](https://www.drupal.org/project/acl) (Access Control List) module.
It lets site administrators—and optionally content authors—grant or revoke
per-user view, update, and delete rights on individual nodes.

## Requirements

- Drupal 10.3+ or Drupal 11
- [ACL module](https://www.drupal.org/project/acl)
- Core modules: `node`, `user`

## Installation

1. Place this directory under `web/sites/default/modules/classaccess/`.
2. Enable the ACL module first, then enable Class Access:
   ```
   drush en acl classaccess
   ```
3. Rebuild node-access grants:
   ```
   drush php-eval "node_access_rebuild();"
   ```

## Configuration

Navigate to **Administration > Configuration > Class Access** (`/admin/config/classaccess`).

### Main settings tab

| Setting | Description |
|---|---|
| Enabled content types | Tick the types whose nodes Class Access should manage. |
| Auto-create ACLs | When enabled, empty ACLs are created automatically on node insert. |
| Default priority | The grant priority used when writing ACL entries to `acl_node`. Higher numbers win when multiple modules compete. |

### Anonymous user tab

Informational tab explaining how anonymous (uid 0) access interacts with ACLs.

### Bulk operations tab

- **Reset all priorities** — updates every `acl_node` row owned by this module to the current default priority and flags the node-access table for rebuild.
- **Delete all ACLs** — removes every ACL created by this module and flags the node-access table for rebuild.

## Usage

### Node-level access tab

Users who hold any of the per-operation permissions (see below) and visit a
node of an enabled content type will see a **Class Access** local task tab.
The tab contains three sub-forms — *View*, *Update*, *Delete* — each listing
users that have been granted that right on this specific node.

Use the autocomplete field to add a user; click the remove link to revoke access.

### Lock / Unlock button on node edit form

Users with the `classaccess create acl` permission see an extra button on the
node edit form:

- **Lock node (deny all)** — creates empty ACLs for the node (no users), which
  causes the ACL module to emit `grant_view = 0`, effectively hiding the node
  from everyone until users are added or the lock is removed.
- **Unlock node (remove ACL)** — deletes all ACLs for the node, returning
  access control to Drupal's normal permission system.

### User profile tab

Administrators visiting a user profile (`/user/{uid}/classaccess`) can manage
all node-access entries for that user from a single place.

## Permissions

| Permission | Title | Notes |
|---|---|---|
| `administer classaccess` | Administer Class Access | Access the admin UI. Restrict. |
| `access classaccess` | Administer all nodes | Manage ACLs on any node. Restrict. |
| `access classaccess own` | Administer own nodes | Manage ACLs on the user's own nodes. |
| `classaccess create acl` | Create ACLs | Create a new ACL for a node. |
| `classaccess view` | Grant view permission | Add/remove users from the view ACL. |
| `classaccess update` | Grant update permission | Add/remove users from the update ACL. |
| `classaccess delete` | Grant delete permission | Add/remove users from the delete ACL. |

## Key internals

| Function / class | Purpose |
|---|---|
| `classaccess_node_insert()` | Hook: auto-creates ACL rows on node insert when `autoACL` is enabled. |
| `_classaccess_create_acl_rows($nid)` | Creates view/update/delete ACLs for a node; adds the current user to the view ACL. |
| `_classaccess_lock_node($nid)` | Creates empty ACLs (no users) to deny all access. |
| `_classaccess_acl_count($nid)` | Returns the number of ACLs attached to a node. |
| `_classaccess_has_any_user($nid)` | Returns TRUE if at least one user exists in any ACL for the node. |
| `classaccess_reset_priorities()` | Bulk-updates the priority of all ACL entries. |
| `classaccess_delete_all()` | Deletes every ACL owned by this module. |
| `classaccess_disabling()` | Static flag used during module uninstall to signal the ACL hook. |
| `src/Form/SettingsForm.php` | Admin settings form. |
| `src/Form/NodeAccessForm.php` | Per-node view/update/delete ACL management form. |
| `src/Form/UserAccessForm.php` | Per-user node-access management form. |
| `src/Form/AnonForm.php` | Anonymous user information form. |
| `src/Form/BulkOpForm.php` | Bulk operations form (reset priorities, delete all). |
| `src/Controller/AutocompleteController.php` | User autocomplete endpoint for ACL forms. |

## Troubleshooting

- **Nodes unexpectedly hidden** — run `drush php-eval "node_access_rebuild();"` to
  flush and regenerate all node-grant rows.
- **ACL module not found** — Class Access will silently skip all ACL operations if
  the ACL module is disabled; ensure both modules are enabled.
- **Priority conflicts with other access modules** — raise the default priority in
  the Class Access settings so its grants take precedence.
