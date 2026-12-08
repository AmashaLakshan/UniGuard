// ==========================================
// ADMIN BACKUP & RESTORE — REAL MYSQL BACKUPS
// Creates, lists, downloads, deletes, and restores real .sql backups.
// ==========================================
const API_BASE = "/Uniguard/BackEnd/index.php";

let backupData = [];
let restoreTargetFilename = null;

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();
  loadUserProfile();
  await loadBackupsFromServer();
});

function loadUserProfile() {
  const user = (typeof Auth !== 'undefined' && Auth.getCurrentUser) ? Auth.getCurrentUser() : null;
  const welcomeNameElem = document.getElementById("topbar-welcome-name") || document.querySelector(".welcome-name");
  const userNameElem = document.getElementById("topbar-user-name") || document.querySelector(".user-name");
  const userRoleElem = document.getElementById("topbar-user-role") || document.querySelector(".user-role");
  const avatarElem = document.getElementById("topbar-avatar") || document.querySelector(".avatar-letter");

  if (user) {
    const fullName = `${user.fname || ''} ${user.lname || ''}`.trim() || user.username || "Admin";
    const welcomeName = user.fname || user.username || "Admin";
    const initial = (fullName.charAt(0) || "A").toUpperCase();

    if (welcomeNameElem) welcomeNameElem.textContent = welcomeName;
    if (userNameElem) userNameElem.textContent = fullName;
    if (userRoleElem) userRoleElem.textContent = (user.role || "ADMIN").toUpperCase();
    if (avatarElem) avatarElem.textContent = initial;
  } else {
    if (welcomeNameElem) welcomeNameElem.textContent = "Admin";
    if (userNameElem) userNameElem.textContent = "System Admin";
    if (userRoleElem) userRoleElem.textContent = "ADMIN";
    if (avatarElem) avatarElem.textContent = "A";
  }
}

function startLiveClock() {
  updateGreeting();
  const updateClock = () => {
    updateGreeting();
    const now = new Date();
    const timeElem = document.getElementById("current-time");
    const dateElem = document.getElementById("current-date");
    if (timeElem && dateElem) {
      timeElem.textContent = now.toLocaleTimeString('en-US', { hour12: true });
      dateElem.textContent = now.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }
  };
  updateClock();
  setInterval(updateClock, 1000);
}

async function loadBackupsFromServer() {
  try {
    const res = await fetch(`${API_BASE}?action=list_backups`);
    const json = await res.json();
    if (res.ok && json.status === "success" && Array.isArray(json.data)) {
      backupData = json.data;
    } else {
      backupData = [];
    }
  } catch (err) {
    console.error("Failed to list backups:", err);
    backupData = [];
  }
  renderBackupTable();
  updateBackupMetrics();
}

function formatBackupSize(b) {
  if ((b.sizeBytes || 0) >= 1024 * 1024) {
    return `${Number(b.sizeMb || 0).toFixed(2)} MB`;
  }
  return `${Number(b.sizeKb || 0).toFixed(1)} KB`;
}

function renderBackupTable() {
  const tbody = document.getElementById("backup-table-body");
  if (!tbody) return;
  tbody.innerHTML = "";

  if (backupData.length === 0) {
    tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding: 2rem; color: #94a3b8;">No SQL backups on server yet. Click "Create Backup Now" to generate a real database backup.</td></tr>`;
    return;
  }

  backupData.forEach((backup) => {
    const typeClass = backup.type === "Manual" ? "manual" : "automatic";
    const safeFile = escapeHtml(backup.filename);
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td>
        <div class="file-cell">
          <i class="fa-solid fa-database"></i>
          <span>${safeFile}</span>
        </div>
      </td>
      <td>${escapeHtml(backup.created)}</td>
      <td><span class="backup-type-badge ${typeClass}">${escapeHtml(backup.type)}</span></td>
      <td>${formatBackupSize(backup)}</td>
      <td class="text-right">
        <div class="action-btns">
          <button class="btn-icon" title="Download SQL Backup" onclick="downloadBackup('${safeFile}')">
            <i class="fa-solid fa-download"></i>
          </button>
          <button class="btn-icon" title="Restore From This Backup" onclick="openRestoreModal('${safeFile}')">
            <i class="fa-solid fa-clock-rotate-left"></i>
          </button>
          <button class="btn-icon delete" title="Remove Backup" onclick="deleteBackup('${safeFile}')">
            <i class="fa-solid fa-trash-can"></i>
          </button>
        </div>
      </td>
    `;
    tbody.appendChild(tr);
  });
}

function updateBackupMetrics() {
  const lastEl = document.getElementById("last-backup-time");
  const countEl = document.getElementById("total-backup-count");
  const storageEl = document.getElementById("storage-used");

  if (lastEl) lastEl.textContent = backupData.length > 0 ? backupData[0].created : "No backups yet";
  if (countEl) countEl.textContent = backupData.length;
  const totalBytes = backupData.reduce((sum, b) => sum + (b.sizeBytes || 0), 0);
  if (storageEl) {
    storageEl.textContent = totalBytes >= 1024 * 1024
      ? `${(totalBytes / (1024 * 1024)).toFixed(2)} MB`
      : `${(totalBytes / 1024).toFixed(1)} KB`;
  }
}

async function createBackup() {
  const btn = document.getElementById("createBackupBtn");
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Creating Backup...`;
  }

  try {
    const res = await fetch(`${API_BASE}?action=create_backup`, { method: "POST" });
    const json = await res.json();
    if (res.ok && json.status === "success") {
      await loadBackupsFromServer();
      showToast(`Backup "${json.data?.filename || ''}" created successfully.`);
    } else {
      showToast(json.message || "Failed to create database backup.");
    }
  } catch (err) {
    console.error("Create backup error:", err);
    showToast("Network error creating backup.");
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = `<i class="fa-solid fa-circle-plus"></i> Create Backup Now`;
    }
  }
}

function downloadBackup(filename) {
  showToast(`Downloading "${filename}"...`);
  window.location.href = `${API_BASE}?action=download_backup&filename=${encodeURIComponent(filename)}`;
}

function openRestoreModal(filename) {
  const backup = backupData.find(b => b.filename === filename);
  if (!backup) return;
  restoreTargetFilename = filename;
  const modalText = document.getElementById("restoreModalText");
  if (modalText) {
    modalText.textContent = `You are about to restore the live MySQL database from "${backup.filename}" (${backup.created}). Existing tables will be overwritten.`;
  }
  openModal("restoreModal");
}

async function confirmRestore() {
  const filename = restoreTargetFilename;
  closeModal("restoreModal");
  if (!filename) return;

  showToast(`Restoring database from "${filename}"...`);
  try {
    const res = await fetch(`${API_BASE}?action=restore_backup`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ filename })
    });
    const json = await res.json();
    if (res.ok && json.status === "success") {
      showToast(json.message || `Database restored from "${filename}".`);
    } else {
      showToast(json.message || "Database restore failed.");
    }
  } catch (err) {
    showToast("Network error restoring backup.");
  }
}

async function deleteBackup(filename) {
  if (!confirm(`Permanently delete backup "${filename}" from server? This cannot be undone.`)) return;

  try {
    const res = await fetch(`${API_BASE}?action=delete_backup`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ filename })
    });
    const json = await res.json();
    if (res.ok && json.status === "success") {
      await loadBackupsFromServer();
      showToast("Backup removed from server.");
    } else {
      showToast(json.message || "Failed to remove backup.");
    }
  } catch (err) {
    showToast("Network error removing backup.");
  }
}

function escapeHtml(str) {
  return String(str ?? "").replace(/[&<>'"]/g, (t) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "'": "&#39;", '"': "&quot;" }[t] || t));
}

function openModal(modalId) {
  document.getElementById(modalId)?.classList.add("active");
}

function closeModal(modalId) {
  document.getElementById(modalId)?.classList.remove("active");
}

function showToast(message) {
  const toast = document.getElementById("saveToast");
  const text = document.getElementById("saveToastText");
  if (!toast || !text) return;
  text.textContent = message;
  toast.classList.add("show");
  clearTimeout(window._toastTimer);
  window._toastTimer = setTimeout(() => toast.classList.remove("show"), 3000);
}

function updateGreeting() {
  const elements = document.querySelectorAll(".welcome-hi");
  if (!elements.length) return;
  const hour = new Date().getHours();
  let greetingText = "Good morning";
  if (hour >= 12 && hour < 17) greetingText = "Good afternoon";
  else if (hour >= 17) greetingText = "Good evening";
  elements.forEach((el) => {
    const text = el.textContent || "";
    el.textContent = greetingText + (text.trim().endsWith(",") ? "," : "");
  });
}

(function() { if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", updateGreeting); } else { updateGreeting(); } })();
