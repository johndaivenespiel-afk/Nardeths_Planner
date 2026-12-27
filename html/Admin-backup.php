<?php
require_once __DIR__ . '/../backend/config/database.php';
start_secure_session();
if (!is_array($_SESSION['user'] ?? null) || ($_SESSION['user']['role'] ?? '') !== 'admin') {
    header('Location: log-in.html', true, 303);
    exit;
}
?><!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="theme-color" content="#173c2b" />
    <title>Backup &amp; Restore | Nardeth Admin</title>
    <link rel="stylesheet" href="../css/admin.css?v=sidebar-nav-compact-20261212-v3" />
    <link rel="stylesheet" href="../css/ui-polish.css?v=sidebar-nav-compact-20261212-v3" />
    <link rel="stylesheet" href="../css/admin-backup.css?v=backup-admin-20261212-v6" />
  </head>
  <body class="admin admin-backup-page">
    <aside class="sidebar">
      <a class="sidebar__brand" href="Admin-dashboard.html">
        <img src="../Assets/imagess/logoo.png" alt="Nardeth logo" />
        <span>Wedding &amp; Events Catering Services</span>
      </a>
      <nav class="sidebar__nav" aria-label="Admin navigation">
        <span class="sidebar__nav-category">Overview</span>
        <a href="Admin-dashboard.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#dashboard"></use></svg><span>Dashboard</span></a>
        <span class="sidebar__nav-category">Event Operations</span>
        <a href="Admin-bookings.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#bookings"></use></svg><span>Bookings</span></a>
        <a href="Admin-appointments.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#appointment"></use></svg><span>Appointment</span></a>
        <a href="Admin-calendar.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#calendar"></use></svg><span>Activities</span></a>
        <a href="Admin-packages.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#packages"></use></svg><span>Packages</span></a>
        <span class="sidebar__nav-category">Administration</span>
        <a href="Admin-customers.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#customers"></use></svg><span>Customers</span></a>
        <a href="Admin-payments.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#payments"></use></svg><span>Payments</span></a>
        <a href="Admin-reports.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#dashboard"></use></svg><span>Reports</span></a>
        <a href="Admin-notifications.html"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#notifications"></use></svg><span>Notifications</span></a>
        <span class="sidebar__nav-category">SYSTEM MANAGEMENT</span>
        <a href="Admin-backup.php" aria-current="page"><svg class="admin-nav-icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#backup"></use></svg><span>Backup &amp; Restore</span></a>
      </nav>
    </aside>

    <div class="admin-main">
      <header class="admin-app-header">
        <div class="admin-app-header__welcome">
          <svg class="admin-app-header__sun" aria-hidden="true"><use href="../Assets/admin-icons.svg#sun"></use></svg>
          <div><h2>Good day, Admin!</h2><p>Keep a protected copy of your database and restore it when needed.</p></div>
        </div>
        <div class="admin-app-header__actions">
          <a class="admin-header-icon-button" href="Admin-notifications.html" aria-label="Notifications"><svg aria-hidden="true"><use href="../Assets/admin-icons.svg#notifications"></use></svg></a>
          <a class="admin-profile-button" href="Admin-profile.html" aria-label="Open admin profile"><svg class="admin-profile-button__icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#profile"></use></svg><span>Admin</span></a>
          <a class="admin-header-logout" href="log-in.html" data-logout aria-label="Log out"><svg class="admin-header-logout__icon" aria-hidden="true"><use href="../Assets/admin-icons.svg#logout"></use></svg><span>Logout</span></a>
        </div>
      </header>

      <main class="content backup-content">
        <section class="backup-heading">
          <div><p class="backup-eyebrow">System management</p><h1>Backup &amp; Restore</h1><p>Database: <strong id="overview-database">Loading…</strong> · <span id="overview-connection">Checking connection</span>. Download protected SQL backups and restore a verified snapshot.</p></div>
          <span class="backup-secure-badge"><svg aria-hidden="true"><use href="../Assets/admin-icons.svg#backup"></use></svg> Admin only</span>
        </section>

        <section class="backup-overview" aria-label="Database overview">
          <article class="backup-stat-card"><span class="backup-stat-card__label">Database tables</span><strong id="overview-tables">—</strong><span class="backup-stat-card__note">Tables in the database</span></article>
          <article class="backup-stat-card"><span class="backup-stat-card__label">Available backups</span><strong id="overview-backups">—</strong><span class="backup-stat-card__note">Verified files in protected storage</span></article>
          <article class="backup-stat-card"><span class="backup-stat-card__label">Last successful backup</span><strong id="overview-last-backup">None yet</strong><span class="backup-stat-card__note" id="overview-last-backup-time">No successful backup has been created</span></article>
        </section>

        <section class="backup-actions-grid">
          <article class="backup-panel backup-create-panel">
            <div class="backup-panel__icon"><svg aria-hidden="true"><use href="../Assets/admin-icons.svg#backup"></use></svg></div>
            <p class="backup-eyebrow">Create a copy</p><h2>Create database backup</h2>
            <p>Exports the database schema, records, indexes, and relationships into a downloadable SQL file.</p>
            <button class="backup-button backup-button--primary" id="create-backup" type="button"><svg aria-hidden="true"><use href="../Assets/admin-icons.svg#backup"></use></svg><span>Create Backup</span></button>
            <div class="backup-progress" id="create-progress" hidden><span class="backup-spinner" aria-hidden="true"></span><span>Creating and verifying the database export…</span></div>
            <p class="backup-inline-error" id="create-error" role="alert" hidden></p>
          </article>

          <article class="backup-panel backup-restore-panel">
            <div class="backup-panel__icon backup-panel__icon--restore"><svg aria-hidden="true"><use href="../Assets/admin-icons.svg#restore"></use></svg></div>
            <p class="backup-eyebrow">Restore a copy</p><h2>Restore database</h2>
            <p>Select a SQL backup from your computer. The file is checked before any restore can begin.</p>
            <input id="backup-file" class="backup-file-input" type="file" accept=".sql,application/sql,text/plain" />
            <label class="backup-file-picker" for="backup-file"><svg aria-hidden="true"><use href="../Assets/admin-icons.svg#upload"></use></svg><span>Choose SQL file</span></label>
            <div class="backup-selected-file" id="selected-file" hidden></div>
            <button class="backup-button backup-button--outline" id="validate-backup" type="button" disabled>Upload &amp; validate backup</button>
            <div class="backup-progress" id="restore-progress" hidden><span class="backup-spinner" aria-hidden="true"></span><span id="restore-progress-text">Validating backup…</span></div>
            <p class="backup-inline-error" id="restore-error" role="alert" hidden></p>
            <p class="backup-safety-note"><strong>Restore safety:</strong> A safety backup of the current database is created first. Restore replaces current database information.</p>
          </article>
        </section>

        <section class="backup-history-panel" aria-labelledby="history-title">
          <div class="backup-history-heading"><div><p class="backup-eyebrow">Protected server storage</p><h2 id="history-title">Backup history</h2><p>Only completed backups stored by this application are listed here.</p></div><div class="backup-history-tools"><button class="backup-delete-selected" type="button" id="delete-selected" disabled>Delete selected</button><button class="backup-refresh-button" type="button" id="refresh-backups">Refresh</button></div></div>
          <div class="backup-table-wrap">
            <table class="backup-table"><thead><tr><th scope="col"><input type="checkbox" id="select-all-backups" aria-label="Select all backups" /></th><th scope="col">Filename</th><th scope="col">Backup type</th><th scope="col">Date &amp; time</th><th scope="col">File size</th><th scope="col">Status</th><th scope="col"><span class="backup-visually-hidden">Actions</span></th></tr></thead><tbody id="backup-history"><tr><td colspan="7" class="backup-table-empty">Loading backup history…</td></tr></tbody></table>
          </div>
          <p class="backup-inline-error" id="history-error" role="alert" hidden></p>
        </section>
        <p class="backup-file-limitation">Database backups do not include uploaded profile photos or other files stored on the server. Back those up separately from the <code>Assets/uploads</code> directory.</p>
      </main>
    </div>

    <dialog class="backup-confirm-dialog" id="restore-confirm-dialog" aria-labelledby="restore-confirm-title">
      <form id="restore-confirm-form" method="dialog">
        <p class="backup-eyebrow">Final confirmation</p><h2 id="restore-confirm-title">Restore database?</h2>
        <div class="backup-warning-box"><strong>This will replace data in <span id="confirm-database">nardeth_catering_db</span>.</strong><p>Newer records may be replaced by older backup data. A safety backup is created before the restore starts.</p></div>
        <dl class="backup-confirm-file"><div><dt>Selected file</dt><dd id="confirm-filename">—</dd></div><div><dt>File size</dt><dd id="confirm-filesize">—</dd></div><div><dt>Target database</dt><dd id="confirm-target">nardeth_catering_db</dd></div></dl>
        <label class="backup-confirm-input"><span>Type <b id="required-confirmation">RESTORE nardeth_catering_db</b> to continue</span><input id="restore-confirmation" autocomplete="off" required /></label>
        <div class="backup-progress" id="restore-confirm-progress" hidden><span class="backup-spinner" aria-hidden="true"></span><span>Creating a safety backup and restoring the database…</span></div>
        <div class="backup-confirm-actions"><button class="backup-button backup-button--outline" type="button" id="cancel-restore">Cancel</button><button class="backup-button backup-button--danger" type="submit" id="confirm-restore" disabled>Restore database</button></div>
      </form>
    </dialog>
    <dialog class="backup-confirm-dialog" id="delete-confirm-dialog" aria-labelledby="delete-confirm-title">
      <div>
        <p class="backup-eyebrow">Permanent deletion</p><h2 id="delete-confirm-title">Delete selected backups?</h2>
        <div class="backup-warning-box"><strong>These files will be permanently removed from protected server storage.</strong><p>This does not change the live database, but deleted backups cannot be restored from this page.</p></div>
        <ul class="backup-delete-list" id="delete-backup-list"></ul>
        <div class="backup-confirm-actions"><button class="backup-button backup-button--outline" type="button" id="cancel-delete">Cancel</button><button class="backup-button backup-button--danger" type="button" id="confirm-delete">Delete backups</button></div>
      </div>
    </dialog>
    <script src="../js/backend.js?v=backup-feedback-20261212-v1" defer></script>
    <script src="../js/admin-backup.js?v=backup-admin-20261212-v2" defer></script>
  </body>
</html>
