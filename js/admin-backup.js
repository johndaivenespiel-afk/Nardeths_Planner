(() => {
  "use strict";

  const API_ROOT = "../backend/backup";
  const $ = (selector) => document.querySelector(selector);
  const ui = {
    create: $("#create-backup"), createProgress: $("#create-progress"), createError: $("#create-error"),
    file: $("#backup-file"), fileInfo: $("#selected-file"), validate: $("#validate-backup"),
    restoreProgress: $("#restore-progress"), restoreProgressText: $("#restore-progress-text"), restoreError: $("#restore-error"),
    history: $("#backup-history"), historyError: $("#history-error"),
    deleteSelected: $("#delete-selected"), selectAll: $("#select-all-backups"),
    deleteDialog: $("#delete-confirm-dialog"), deleteList: $("#delete-backup-list"), deleteConfirm: $("#confirm-delete"),
    dialog: $("#restore-confirm-dialog"), confirmForm: $("#restore-confirm-form"), confirmation: $("#restore-confirmation"),
    confirmButton: $("#confirm-restore"),
  };
  if (!ui.create || !ui.file || !ui.history) return;

  let csrfToken = "";
  let overview = null;
  let stagedBackup = null;
  let pendingRestore = false;

  const esc = (value) => String(value ?? "").replace(/[&<>"']/g, (character) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
  })[character]);

  function feedback(message, kind = "success") {
    if (typeof window.showAdminToast === "function") window.showAdminToast(message, kind, document.body);
  }

  function setError(element, message = "") {
    element.textContent = message;
    element.hidden = !message;
  }

  async function requireAdmin() {
    const response = await fetch("../backend/auth/session.php", { credentials: "same-origin", headers: { Accept: "application/json" } });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.user || result.user.role !== "admin") {
      location.replace("log-in.html");
      return false;
    }
    csrfToken = result.csrf_token || "";
    return true;
  }

  async function request(path, options = {}) {
    const headers = { Accept: "application/json", ...(options.headers || {}) };
    if (options.body && !(options.body instanceof FormData)) {
      headers["Content-Type"] = "application/json";
      headers["X-CSRF-Token"] = csrfToken;
    } else if (options.body instanceof FormData) {
      headers["X-CSRF-Token"] = csrfToken;
    }
    const response = await fetch(`${API_ROOT}/${path}`, { ...options, headers, credentials: "same-origin" });
    const result = await response.json().catch(() => ({}));
    if (response.status === 401) {
      location.replace("log-in.html");
      throw new Error("Your session has ended. Sign in again.");
    }
    if (response.status === 403) throw new Error("Only an administrator can use Backup & Restore.");
    if (!response.ok) throw new Error(result.error || "The backup request could not be completed.");
    return result;
  }

  function formatSize(bytes) {
    const size = Number(bytes);
    if (!Number.isFinite(size) || size < 0) return "—";
    if (size < 1024) return `${size} B`;
    const units = ["KB", "MB", "GB", "TB"];
    let value = size;
    let unit = -1;
    do { value /= 1024; unit += 1; } while (value >= 1024 && unit < units.length - 1);
    return `${value.toFixed(value >= 100 ? 0 : 1)} ${units[unit]}`;
  }

  function formatDate(value, includeTime = true) {
    if (!value) return "—";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "—";
    return new Intl.DateTimeFormat("en-PH", includeTime
      ? { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Manila" }
      : { dateStyle: "medium", timeZone: "Asia/Manila" }).format(date);
  }

  function backupType(type) {
    if (type === "manual") return { label: "Manual", className: "backup-type--manual" };
    if (type === "automatic_safety") return { label: "Automatic · restore safety", className: "backup-type--automatic" };
    return { label: "Type not recorded", className: "backup-type--unknown" };
  }

  function renderOverview(data) {
    overview = data;
    $("#overview-database").textContent = data.database_name || "—";
    $("#overview-connection").textContent = data.connection_status || "Unknown";
    $("#overview-tables").textContent = Number(data.table_count || 0).toLocaleString("en-PH");
    $("#overview-backups").textContent = Number(data.available_backup_count || 0).toLocaleString("en-PH");
    const last = data.last_successful_backup;
    $("#overview-last-backup").textContent = last ? formatDate(last.created_at, false) : "None yet";
    $("#overview-last-backup-time").textContent = last ? `${formatDate(last.created_at)} · ${formatSize(last.size_bytes)}` : "No successful backup has been created";
    renderHistory(Array.isArray(data.history) ? data.history : []);
  }

  function renderHistory(items) {
    if (!items.length) {
      ui.history.innerHTML = '<tr><td colspan="7" class="backup-table-empty">No database backups are stored yet.</td></tr>';
      ui.selectAll.checked = false;
      ui.selectAll.disabled = true;
      syncDeleteSelection();
      return;
    }
    ui.selectAll.disabled = false;
    ui.history.innerHTML = items.map((item) => {
      const available = item.status === "available";
      const type = backupType(item.backup_type);
      const download = available
        ? `<a class="backup-download-link" href="${API_ROOT}/download.php?filename=${encodeURIComponent(item.filename)}">Download <span aria-hidden="true">↓</span></a>`
        : '<span class="backup-download-link" aria-disabled="true">Unavailable</span>';
      return `<tr>
        <td><input class="backup-row-select" type="checkbox" value="${esc(item.filename)}" aria-label="Select ${esc(item.filename)}" /></td>
        <td><span class="backup-table__filename">${esc(item.filename)}</span></td>
        <td><span class="backup-type ${type.className}">${esc(type.label)}</span></td>
        <td>${esc(formatDate(item.created_at))}</td>
        <td>${esc(formatSize(item.size_bytes))}</td>
        <td><span class="backup-status${available ? "" : " backup-status--unavailable"}">${available ? "Available" : "Unavailable"}</span></td>
        <td>${download}</td>
      </tr>`;
    }).join("");
    ui.selectAll.checked = false;
    syncDeleteSelection();
  }

  function selectedBackupNames() {
    return [...ui.history.querySelectorAll(".backup-row-select:checked")].map((input) => input.value);
  }

  function syncDeleteSelection() {
    const count = selectedBackupNames().length;
    ui.deleteSelected.disabled = count === 0;
    ui.deleteSelected.textContent = count ? `Delete selected (${count})` : "Delete selected";
    const visibleCount = ui.history.querySelectorAll(".backup-row-select").length;
    ui.selectAll.checked = count > 0 && count === visibleCount;
  }

  async function loadOverview() {
    setError(ui.historyError);
    try {
      const result = await request("overview.php", { method: "GET" });
      renderOverview(result);
    } catch (error) {
      setError(ui.historyError, error.message);
      $("#overview-connection").textContent = "Unavailable";
      $("#overview-database").textContent = "Could not load";
    }
  }

  function startDownload(filename) {
    const link = document.createElement("a");
    link.href = `${API_ROOT}/download.php?filename=${encodeURIComponent(filename)}`;
    link.download = filename;
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
  }

  ui.create.addEventListener("click", async () => {
    setError(ui.createError);
    ui.create.disabled = true;
    ui.createProgress.hidden = false;
    try {
      const result = await request("create.php", { method: "POST", body: "{}" });
      startDownload(result.backup.filename);
      feedback("Database backup created and downloaded.");
      await loadOverview();
    } catch (error) {
      setError(ui.createError, error.message);
      feedback(error.message, "error");
    } finally {
      ui.create.disabled = false;
      ui.createProgress.hidden = true;
    }
  });

  ui.file.addEventListener("change", () => {
    stagedBackup = null;
    ui.validate.disabled = !ui.file.files?.length;
    setError(ui.restoreError);
    if (!ui.file.files?.length) {
      ui.fileInfo.hidden = true;
      ui.fileInfo.textContent = "";
      return;
    }
    const file = ui.file.files[0];
    ui.fileInfo.hidden = false;
    ui.fileInfo.innerHTML = `<strong>${esc(file.name)}</strong>${esc(formatSize(file.size))}`;
  });

  ui.validate.addEventListener("click", async () => {
    const file = ui.file.files?.[0];
    if (!file) return;
    setError(ui.restoreError);
    ui.validate.disabled = true;
    ui.file.disabled = true;
    ui.restoreProgress.hidden = false;
    ui.restoreProgressText.textContent = "Uploading and validating backup…";
    try {
      if (overview?.max_upload_bytes && file.size > Number(overview.max_upload_bytes)) {
        throw new Error(`This file exceeds the configured restore size limit of ${formatSize(overview.max_upload_bytes)}.`);
      }
      const chunkSize = Number(overview?.upload_chunk_bytes || 0);
      if (!chunkSize) throw new Error("The server upload limits are too small. Increase upload_max_filesize and post_max_size in PHP configuration.");
      const started = await request("init-upload.php", {
        method: "POST",
        body: JSON.stringify({ filename: file.name, size_bytes: file.size }),
      });
      const upload = started.upload;
      for (let index = 0; index < upload.chunk_count; index += 1) {
        const start = index * upload.chunk_size_bytes;
        const part = file.slice(start, Math.min(file.size, start + upload.chunk_size_bytes));
        const form = new FormData();
        form.append("upload_token", upload.token);
        form.append("chunk_index", String(index));
        form.append("file_chunk", part, `backup-part-${index}.sql`);
        await request("upload-chunk.php", { method: "POST", body: form });
        const percent = Math.round(((index + 1) / upload.chunk_count) * 100);
        ui.restoreProgressText.textContent = `Uploading backup parts… ${percent}%`;
      }
      ui.restoreProgressText.textContent = "Verifying the uploaded SQL backup…";
      const result = await request("upload.php", {
        method: "POST",
        body: JSON.stringify({ upload_token: upload.token }),
      });
      stagedBackup = result.staged_backup;
      $("#confirm-database").textContent = stagedBackup.database;
      $("#confirm-target").textContent = stagedBackup.database;
      $("#confirm-filename").textContent = stagedBackup.original_filename;
      $("#confirm-filesize").textContent = formatSize(stagedBackup.size_bytes);
      $("#required-confirmation").textContent = `RESTORE ${stagedBackup.database}`;
      ui.confirmation.value = "";
      ui.confirmButton.disabled = true;
      ui.dialog.showModal();
    } catch (error) {
      setError(ui.restoreError, error.message);
      feedback(error.message, "error");
    } finally {
      ui.file.disabled = false;
      ui.validate.disabled = !ui.file.files?.length;
      ui.restoreProgress.hidden = true;
    }
  });

  ui.confirmation.addEventListener("input", () => {
    const target = stagedBackup ? `RESTORE ${stagedBackup.database}` : "";
    ui.confirmButton.disabled = ui.confirmation.value.trim() !== target || pendingRestore;
  });

  $("#cancel-restore").addEventListener("click", () => ui.dialog.close());
  ui.dialog.addEventListener("cancel", (event) => {
    if (pendingRestore) event.preventDefault();
  });
  ui.dialog.addEventListener("click", (event) => {
    if (event.target === ui.dialog && !pendingRestore) ui.dialog.close();
  });

  ui.confirmForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!stagedBackup || pendingRestore || ui.confirmation.value.trim() !== `RESTORE ${stagedBackup.database}`) return;
    pendingRestore = true;
    ui.confirmButton.disabled = true;
    $("#cancel-restore").disabled = true;
    $("#restore-confirm-progress").hidden = false;
    ui.restoreProgress.hidden = false;
    ui.restoreProgressText.textContent = "Creating a safety backup and restoring the database…";
    try {
      const result = await request("restore.php", {
        method: "POST",
        body: JSON.stringify({
          stage_token: stagedBackup.token,
          database_name: stagedBackup.database,
          confirmation_text: ui.confirmation.value.trim(),
          confirmed: true,
        }),
      });
      ui.dialog.close();
      stagedBackup = null;
      ui.file.value = "";
      ui.fileInfo.hidden = true;
      ui.validate.disabled = true;
      feedback(`Restore completed. Safety backup retained: ${result.safety_backup}`);
      await loadOverview();
    } catch (error) {
      ui.dialog.close();
      setError(ui.restoreError, error.message);
      feedback(error.message, "error");
      await loadOverview();
    } finally {
      pendingRestore = false;
      $("#cancel-restore").disabled = false;
      $("#restore-confirm-progress").hidden = true;
      ui.restoreProgress.hidden = true;
    }
  });

  $("#refresh-backups").addEventListener("click", loadOverview);
  ui.history.addEventListener("change", (event) => {
    if (event.target.matches(".backup-row-select")) syncDeleteSelection();
  });
  ui.selectAll.addEventListener("change", () => {
    ui.history.querySelectorAll(".backup-row-select").forEach((input) => { input.checked = ui.selectAll.checked; });
    syncDeleteSelection();
  });
  ui.deleteSelected.addEventListener("click", () => {
    const names = selectedBackupNames();
    if (!names.length) return;
    ui.deleteList.innerHTML = names.map((name) => `<li>${esc(name)}</li>`).join("");
    ui.deleteDialog.showModal();
  });
  $("#cancel-delete").addEventListener("click", () => ui.deleteDialog.close());
  ui.deleteDialog.addEventListener("click", (event) => {
    if (event.target === ui.deleteDialog) ui.deleteDialog.close();
  });
  ui.deleteConfirm.addEventListener("click", async () => {
    const filenames = selectedBackupNames();
    if (!filenames.length) return ui.deleteDialog.close();
    ui.deleteConfirm.disabled = true;
    try {
      const result = await request("delete.php", { method: "POST", body: JSON.stringify({ filenames }) });
      ui.deleteDialog.close();
      await loadOverview();
      if (result.failed?.length) {
        setError(ui.historyError, `Could not delete: ${result.failed.join(", ")}`);
        feedback("Some selected backups could not be deleted.", "error");
      } else {
        feedback(`${result.deleted.length} backup${result.deleted.length === 1 ? "" : "s"} deleted.`);
      }
    } catch (error) {
      ui.deleteDialog.close();
      setError(ui.historyError, error.message);
      feedback(error.message, "error");
    } finally {
      ui.deleteConfirm.disabled = false;
      syncDeleteSelection();
    }
  });

  (async () => {
    try {
      if (await requireAdmin()) await loadOverview();
    } catch (_) {
      location.replace("log-in.html");
    }
  })();
})();
