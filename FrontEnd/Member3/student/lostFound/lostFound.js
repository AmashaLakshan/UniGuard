// ==========================================
// STUDENT LOST & FOUND - REAL-TIME DB INTEGRATION
// - Public Feed displays ONLY Found items posted by JSO
// - Students submit Lost item reports directly to JSO / Marshal Office
// - Displays JSO response message when reported lost item is found
// ==========================================

const API_BASE = "/Uniguard/BackEnd/index.php";

let currentStudent = null;
let myReportsData = [];
let publicFeedData = [];
let currentPhotoFile = null;
let currentPhotoDataUrl = null;
let pollingInterval = null;

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();
  await loadStudentProfile();
  await refreshAllData();

  // Periodic real-time sync (every 20 seconds)
  pollingInterval = setInterval(refreshAllData, 20000);

  const searchInput = document.getElementById("lf-search-input");
  if (searchInput) {
    searchInput.addEventListener("input", filterTable);
  }
});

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

// ==========================================
// USER AUTH & PROFILE SYNC
// ==========================================
async function loadStudentProfile() {
  try {
    let url = `${API_BASE}?action=get_profile&role=Student`;
    if (window.Auth && typeof window.Auth.getCurrentUser === "function") {
      const u = window.Auth.getCurrentUser();
      if (u && String(u.role || "").toLowerCase() === "student" && (u.id || u.email)) {
        if (u.id) url += "&id=" + encodeURIComponent(u.id);
        if (u.email) url += "&email=" + encodeURIComponent(u.email);
      }
    }

    const res = await fetch(url);
    const json = await res.json();

    if (res.ok && json.status === "success" && json.data) {
      currentStudent = json.data;
      sessionStorage.setItem("uniguard_user", JSON.stringify(currentStudent));
    } else {
      const cached = sessionStorage.getItem("uniguard_user");
      if (cached) currentStudent = JSON.parse(cached);
    }
  } catch (err) {
    console.warn("Failed to fetch fresh profile, checking local session:", err);
    const cached = sessionStorage.getItem("uniguard_user");
    if (cached) currentStudent = JSON.parse(cached);
  }

  syncTopbarProfile();
}

function syncTopbarProfile() {
  if (!currentStudent) return;

  const welcomeNameElem = document.getElementById("topbar-welcome-name");
  const userNameElem = document.getElementById("topbar-user-name");
  const avatarElem = document.getElementById("topbar-avatar");

  const fullName = [currentStudent.fname, currentStudent.lname].filter(Boolean).join(" ")
    || currentStudent.name
    || currentStudent.username
    || "Student";
  const firstName = currentStudent.fname || fullName.split(" ")[0] || "Student";

  if (welcomeNameElem) welcomeNameElem.textContent = firstName;
  if (userNameElem) userNameElem.textContent = fullName;
  if (avatarElem && currentStudent.profile_picture) {
    avatarElem.src = currentStudent.profile_picture;
  }
}

// ==========================================
// DATA REFRESH ORCHESTRATION
// ==========================================
async function refreshAllData() {
  await Promise.all([
    loadMyReports(),
    loadPublicFeed(),
    loadMetrics()
  ]);
}

// ==========================================
// MY LOST ITEM REPORTS TABLE (REAL-TIME DB)
// ==========================================
async function loadMyReports() {
  try {
    let url = `${API_BASE}?action=get_my_lost_found_reports`;
    if (currentStudent) {
      if (currentStudent.id) url += `&user_id=${encodeURIComponent(currentStudent.id)}`;
      if (currentStudent.email) url += `&email=${encodeURIComponent(currentStudent.email)}`;
      if (currentStudent.phone) url += `&contact=${encodeURIComponent(currentStudent.phone)}`;
    }

    const res = await fetch(url);
    const json = await res.json();

    if (json.status === "success" && Array.isArray(json.data)) {
      myReportsData = json.data;
      renderTable(myReportsData);
    }
  } catch (err) {
    console.error("Error loading personal lost reports:", err);
  }
}

function formatLostStatus(status) {
  const st = (status || "Pending").toLowerCase();
  if (st === "matched") return { label: "Found — Collect at Marshal Office", cls: "matched" };
  if (st === "returned" || st === "claimed") return { label: "Collected / Returned", cls: "claimed" };
  return { label: "Under JSO Review", cls: "pending" };
}

function renderTable(dataToRender = myReportsData) {
  const grid = document.getElementById("lf-reports-grid");
  if (!grid) return;

  if (dataToRender.length === 0) {
    grid.innerHTML = `<div class="my-reports-empty">No lost item reports submitted yet. Click "Report Lost Item" above to notify the Marshal Office.</div>`;
    return;
  }

  grid.innerHTML = dataToRender.map((entry) => {
    const stInfo = formatLostStatus(entry.status);
    const formattedDate = entry.item_date || (entry.created_at ? entry.created_at.split(" ")[0] : "Recently");
    const thumbHtml = entry.photo
      ? `<img src="${escapeHTML(entry.photo)}" alt="${escapeHTML(entry.item_name)}">`
      : `<i class="fa-solid fa-box-open"></i>`;

    const msgBlock = entry.jso_message
      ? `<div class="my-report-msg"><strong><i class="fa-solid fa-envelope-circle-check" style="margin-right:4px;"></i>Marshal Office:</strong> ${escapeHTML(entry.jso_message)}</div>`
      : "";

    return `
      <div class="my-report-card" onclick="viewReportDetails(${entry.id})">
        <div class="my-report-top">
          <div class="my-report-thumb">${thumbHtml}</div>
          <div class="my-report-title">
            <h4>${escapeHTML(entry.item_name)}</h4>
            <div class="my-report-meta">
              <span>${escapeHTML(entry.category || "General")}</span>
              <span>&bull;</span>
              <span><i class="fa-regular fa-calendar" style="margin-right:3px;"></i>${escapeHTML(formattedDate)}</span>
            </div>
          </div>
        </div>
        <div class="my-report-meta">
          <span><i class="fa-solid fa-location-dot" style="margin-right:4px; color:#94a3b8;"></i>${escapeHTML(entry.location || "Campus")}</span>
        </div>
        ${msgBlock}
        <div class="my-report-footer">
          <span class="status-badge ${stInfo.cls}">${escapeHTML(stInfo.label)}</span>
          <span style="color:var(--primary-blue); font-weight:700;">View details &rarr;</span>
        </div>
      </div>
    `;
  }).join("");
}

function filterTable() {
  const query = (document.getElementById("lf-search-input")?.value || "").toLowerCase().trim();
  if (!query) {
    renderTable(myReportsData);
    return;
  }

  const filtered = myReportsData.filter(e =>
    (e.item_name && e.item_name.toLowerCase().includes(query)) ||
    (e.category && e.category.toLowerCase().includes(query)) ||
    (e.location && e.location.toLowerCase().includes(query)) ||
    (e.status && e.status.toLowerCase().includes(query)) ||
    (e.jso_message && e.jso_message.toLowerCase().includes(query))
  );
  renderTable(filtered);
}

// ==========================================
// METRICS (REAL-TIME DB)
// ==========================================
async function loadMetrics() {
  try {
    let url = `${API_BASE}?action=get_lost_found_stats&role=student`;
    if (currentStudent) {
      if (currentStudent.id) url += `&user_id=${encodeURIComponent(currentStudent.id)}`;
      if (currentStudent.email) url += `&email=${encodeURIComponent(currentStudent.email)}`;
      if (currentStudent.phone) url += `&contact=${encodeURIComponent(currentStudent.phone)}`;
    }

    const res = await fetch(url);
    const json = await res.json();

    if (json.status === "success" && json.data) {
      const stats = json.data;
      const totalElem = document.getElementById("total-reports");
      const pendingElem = document.getElementById("pending-reports");
      const claimedElem = document.getElementById("claimed-reports");

      if (totalElem) totalElem.textContent = stats.total_reports ?? 0;
      if (pendingElem) pendingElem.textContent = stats.pending_reports ?? 0;
      if (claimedElem) claimedElem.textContent = stats.claimed_reports ?? 0;
    }
  } catch (err) {
    console.error("Error loading metrics:", err);
  }
}

// ==========================================
// FOUND ITEMS PUBLIC FEED (POSTED BY JSO ONLY)
// ==========================================
async function loadPublicFeed() {
  try {
    const res = await fetch(`${API_BASE}?action=get_lost_found_feed`);
    const json = await res.json();

    if (json.status === "success" && Array.isArray(json.data)) {
      publicFeedData = json.data;
      renderPublicFeed();
    }
  } catch (err) {
    console.error("Error loading found items feed:", err);
  }
}

function renderPublicFeed() {
  const container = document.getElementById("public-feed-grid");
  if (!container) return;

  if (!publicFeedData.length) {
    container.innerHTML = `<p style="color:#94a3b8; font-size:0.9rem; grid-column: 1 / -1; padding: 1.5rem 0; text-align: center;">No found items are currently listed by the Marshal Office (JSO).</p>`;
    return;
  }

  container.innerHTML = publicFeedData.map(item => {
    const isResolved = ["returned", "claimed", "withdrawn"].includes((item.status || "").toLowerCase());

    const claimBtnHtml = isResolved
      ? `<button type="button" class="btn-claim claimed" disabled><i class="fa-solid fa-check"></i> Returned to Owner</button>`
      : `<button type="button" class="btn-claim" onclick="openClaimModal(${item.id})"><i class="fa-solid fa-hand"></i> This Is Mine</button>`;

    return `
      <div class="feed-item-card" data-id="${item.id}">
        <div class="feed-item-banner">
          ${item.photo ? `<img src="${item.photo}" alt="${escapeHTML(item.item_name)}" class="feed-photo" onerror="this.onerror=null;this.parentElement.innerHTML='<i class=\\'fa-solid fa-${item.icon || 'box'}\\'></i>';">` : `<i class="fa-solid fa-${item.icon || 'box'}"></i>`}
        </div>
        <div class="feed-item-body">
          <h4 class="feed-item-title">${escapeHTML(item.item_name)}</h4>
          <p class="feed-item-location"><i class="fa-solid fa-location-dot" style="margin-right:4px; color:#94a3b8;"></i>Found at: ${escapeHTML(item.location || 'Campus')}</p>
          <span class="feed-type-badge feed-badge-found">Found Item</span>
          <p style="font-size:0.8rem; color:#64748b; margin:0.5rem 0 0.75rem; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;">
            ${escapeHTML(item.description || '')}
          </p>
          ${claimBtnHtml}
        </div>
        <div class="feed-item-footer">
          <span><i class="fa-regular fa-clock" style="margin-right:3px;"></i>${escapeHTML(item.time_ago || item.item_date || 'Recently')}</span>
          <span>Posted by ${escapeHTML(item.reported_by_name || 'Marshal Office (JSO)')}</span>
        </div>
      </div>
    `;
  }).join('');
}

// ==========================================
// MODAL HELPERS
// ==========================================
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) modal.classList.add("active");
}

function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) modal.classList.remove("active");
}

// ==========================================
// REPORT LOST ITEM (PRIVATE REPORT TO JSO)
// ==========================================
function openReportModal() {
  const form = document.getElementById("reportForm");
  if (form) form.reset();

  const reportTypeEl = document.getElementById("report-type");
  if (reportTypeEl) reportTypeEl.value = "lost";
  resetPhotoPicker();

  const titleElem = document.getElementById("reportModalTitle");
  const locLabel = document.getElementById("location-label");
  const dateLabel = document.getElementById("location-date-label");
  const submitBtn = document.getElementById("reportSubmitBtn");

  const todayStr = new Date().toISOString().split("T")[0];
  const dateInput = document.getElementById("item-date");
  if (dateInput) dateInput.value = todayStr;

  if (titleElem) titleElem.innerHTML = '<i class="fa-solid fa-box-open"></i> Report Lost Item to JSO';
  if (locLabel) locLabel.textContent = "Last Seen Location";
  if (dateLabel) dateLabel.textContent = "Date Lost";
  if (submitBtn) submitBtn.textContent = "Send Lost Report to JSO";

  openModal("reportModal");
}

function handlePhotoSelect(event) {
  const file = event.target.files[0];
  if (!file) return;

  currentPhotoFile = file;
  const reader = new FileReader();
  reader.onload = (e) => {
    currentPhotoDataUrl = e.target.result;
    const box = document.getElementById("photo-preview-box");
    if (box) box.innerHTML = `<img src="${currentPhotoDataUrl}" alt="Selected item photo" style="width:100%; height:100%; object-fit:cover; border-radius:8px;">`;
  };
  reader.readAsDataURL(file);
}

function resetPhotoPicker() {
  currentPhotoFile = null;
  currentPhotoDataUrl = null;
  const box = document.getElementById("photo-preview-box");
  if (box) box.innerHTML = '<i class="fa-solid fa-image"></i>';
  const fileInput = document.getElementById("item-photo");
  if (fileInput) fileInput.value = "";
}

async function handleReportSubmit(event) {
  event.preventDefault();

  const name = document.getElementById("item-name").value.trim();
  const category = document.getElementById("item-category").value;
  const date = document.getElementById("item-date").value;
  const location = document.getElementById("item-location").value.trim();
  const description = document.getElementById("item-description").value.trim();

  if (!name || !location || !description) {
    alert("Please fill in all required fields.");
    return;
  }

  const submitBtn = document.getElementById("reportSubmitBtn");
  const origBtnText = submitBtn.textContent;
  submitBtn.disabled = true;
  submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting...';

  try {
    const formData = new FormData();
    formData.append("item_name", name);
    formData.append("category", category);
    formData.append("type", "Lost");
    formData.append("is_public_feed", 0);
    formData.append("item_date", date);
    formData.append("location", location);
    formData.append("description", description);
    formData.append("reported_by_role", "Student");

    if (currentStudent) {
      if (currentStudent.id) formData.append("reported_by_id", currentStudent.id);
      const studentName = [currentStudent.fname, currentStudent.lname].filter(Boolean).join(" ")
        || currentStudent.name
        || "Student";
      formData.append("reported_by_name", studentName);
      formData.append("reported_by_contact", currentStudent.email || currentStudent.phone || "");
    }

    if (currentPhotoFile) {
      formData.append("photo", currentPhotoFile);
    } else if (currentPhotoDataUrl) {
      formData.append("photo", currentPhotoDataUrl);
    }

    const res = await fetch(`${API_BASE}?action=create_lost_found_report`, {
      method: "POST",
      body: formData
    });

    const json = await res.json();
    if (res.ok && json.status === "success") {
      closeModal("reportModal");
      resetPhotoPicker();
      await refreshAllData();
      alert("Your lost item report has been submitted to Campus Security (JSO). If found, JSO will send you a message here so you can collect it physically at the Marshal Office.");
    } else {
      alert("Failed to submit report: " + (json.message || "Unknown server error"));
    }
  } catch (err) {
    console.error("Submission error:", err);
    alert("Network error: Could not submit report. Please verify connection.");
  } finally {
    submitBtn.disabled = false;
    submitBtn.textContent = origBtnText;
  }
}

// ==========================================
// REPORT DETAILS, JSO MESSAGE & WITHDRAWAL
// ==========================================
function viewReportDetails(id) {
  const entry = myReportsData.find(e => parseInt(e.id, 10) === parseInt(id, 10));
  if (!entry) return;

  const body = document.getElementById("details-modal-body");
  const stInfo = formatLostStatus(entry.status);
  const statusLower = (entry.status || "pending").toLowerCase();
  const formattedDate = entry.item_date || (entry.created_at ? entry.created_at.split(" ")[0] : "N/A");
  const canWithdraw = ["active", "pending"].includes(statusLower);

  const jsoMessageHtml = entry.jso_message ? `
    <div style="background:#ecfdf5; border:1px solid #a7f3d0; border-left:4px solid #10b981; border-radius:8px; padding:0.9rem 1rem; margin-bottom:1.1rem; color:#065f46;">
      <div style="font-size:0.78rem; font-weight:800; text-transform:uppercase; letter-spacing:0.4px; margin-bottom:4px; display:flex; align-items:center; gap:6px;">
        <i class="fa-solid fa-envelope-circle-check"></i> Message from Marshal Office (${escapeHTML(entry.jso_responded_by || 'JSO')})
      </div>
      <p style="margin:0; font-size:0.88rem; line-height:1.45; white-space:pre-wrap;">${escapeHTML(entry.jso_message)}</p>
      ${entry.jso_responded_at ? `<div style="font-size:0.72rem; color:#047857; margin-top:6px;">Sent on ${escapeHTML(entry.jso_responded_at)}</div>` : ''}
    </div>
  ` : '';

  body.innerHTML = `
    ${jsoMessageHtml}
    ${entry.photo ? `<img src="${entry.photo}" alt="${escapeHTML(entry.item_name)}" class="details-photo" style="width:100%; max-height:220px; object-fit:cover; border-radius:10px; margin-bottom:1rem;">` : ''}
    <div class="details-grid">
      <div class="details-field"><span>Lost Item</span><p style="font-weight:700;">${escapeHTML(entry.item_name)}</p></div>
      <div class="details-field"><span>Category</span><p>${escapeHTML(entry.category || 'Other')}</p></div>
      <div class="details-field"><span>Date Lost</span><p>${escapeHTML(formattedDate)}</p></div>
      <div class="details-field"><span>Last Seen Location</span><p>${escapeHTML(entry.location || 'Not specified')}</p></div>
      <div class="details-field" style="grid-column: 1 / -1;"><span>Status</span><p><span class="status-badge ${stInfo.cls}">${escapeHTML(stInfo.label)}</span></p></div>
    </div>
    <div class="details-field" style="margin-bottom: 1.25rem;">
      <span>Description</span>
      <p style="white-space:pre-wrap; background:#f8fafc; padding:0.75rem; border-radius:8px; border:1px solid #e2e8f0; margin-top:4px;">${escapeHTML(entry.description || 'No description provided.')}</p>
    </div>
    <div class="modal-footer">
      ${canWithdraw ? `<button type="button" class="btn-secondary" style="color:#ef4444; border-color:#fecaca;" onclick="withdrawReport(${entry.id})"><i class="fa-solid fa-trash"></i> Withdraw Report</button>` : ''}
      <button type="button" class="btn-primary" onclick="closeModal('detailsModal')">Close</button>
    </div>
  `;

  openModal("detailsModal");
}

async function withdrawReport(id) {
  if (!confirm("Are you sure you want to withdraw this lost item report?")) {
    return;
  }

  try {
    const formData = new FormData();
    formData.append("id", id);

    const res = await fetch(`${API_BASE}?action=withdraw_lost_found_report`, {
      method: "POST",
      body: formData
    });

    const json = await res.json();
    if (res.ok && json.status === "success") {
      closeModal("detailsModal");
      await refreshAllData();
      alert("Report has been withdrawn.");
    } else {
      alert("Error: " + (json.message || "Failed to withdraw report."));
    }
  } catch (err) {
    console.error("Withdrawal error:", err);
    alert("Network error: Could not complete withdrawal.");
  }
}

// ==========================================
// CLAIM FOUND ITEM WORKFLOW ("THIS IS MINE")
// ==========================================
function openClaimModal(itemId) {
  const item = publicFeedData.find(i => parseInt(i.id, 10) === parseInt(itemId, 10));
  if (!item) return;

  const idInput = document.getElementById("claim-item-id");
  const nameInput = document.getElementById("claim-item-name");
  const notesInput = document.getElementById("claim-notes");
  const phoneInput = document.getElementById("claim-phone");

  if (idInput) idInput.value = item.id;
  if (nameInput) nameInput.value = item.item_name;
  if (notesInput) notesInput.value = "";
  if (phoneInput && currentStudent) {
    phoneInput.value = currentStudent.phone || "";
  }

  const titleElem = document.getElementById("claimModalTitle");
  const submitBtn = document.getElementById("claimSubmitBtn");

  if (titleElem) titleElem.innerHTML = '<i class="fa-solid fa-hand"></i> Claim Ownership ("This Is Mine")';
  if (submitBtn) submitBtn.textContent = "Submit Ownership Claim";

  openModal("claimModal");
}

async function handleClaimSubmit(event) {
  event.preventDefault();

  const itemId = document.getElementById("claim-item-id").value;
  const notes = document.getElementById("claim-notes").value.trim();
  const phone = document.getElementById("claim-phone").value.trim();

  if (!itemId || !notes) {
    alert("Please provide proof of ownership or identifying details.");
    return;
  }

  const submitBtn = document.getElementById("claimSubmitBtn");
  const origBtnText = submitBtn.textContent;
  submitBtn.disabled = true;
  submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting...';

  try {
    const formData = new FormData();
    formData.append("item_id", itemId);
    formData.append("claim_notes", notes);
    formData.append("claimant_phone", phone);
    formData.append("claimant_role", "Student");

    if (currentStudent) {
      const studentName = [currentStudent.fname, currentStudent.lname].filter(Boolean).join(" ")
        || currentStudent.name
        || "Student";
      const identifier = currentStudent.index_number || currentStudent.id_number || currentStudent.email || `STU-${currentStudent.id}`;
      formData.append("claimant_name", studentName);
      formData.append("claimant_identifier", identifier);
    }

    const res = await fetch(`${API_BASE}?action=submit_lost_found_claim`, {
      method: "POST",
      body: formData
    });

    const json = await res.json();
    if (res.ok && json.status === "success") {
      closeModal("claimModal");
      await refreshAllData();
      alert("Your ownership claim has been submitted to the Marshal Office (JSO) for verification. Once approved, please visit the Marshal Office physically with your ID to collect your item.");
    } else {
      alert("Failed to submit claim: " + (json.message || "Unknown error"));
    }
  } catch (err) {
    console.error("Claim error:", err);
    alert("Network error: Could not submit claim.");
  } finally {
    submitBtn.disabled = false;
    submitBtn.textContent = origBtnText;
  }
}

// ==========================================
// UTILITIES
// ==========================================
function escapeHTML(str) {
  if (str === null || str === undefined) return "";
  return String(str).replace(/[&<>'"]/g,
    tag => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      "'": '&#39;',
      '"': '&quot;'
    }[tag] || tag)
  );
}

function updateGreeting() {
  const elements = document.querySelectorAll(".welcome-hi");
  if (!elements.length) return;
  const hour = new Date().getHours();
  let greetingText = "Good morning";
  if (hour >= 12 && hour < 17) {
    greetingText = "Good afternoon";
  } else if (hour >= 17) {
    greetingText = "Good evening";
  }
  elements.forEach((el) => {
    const text = el.textContent || "";
    const hasComma = text.trim().endsWith(",");
    el.textContent = greetingText + (hasComma ? "," : "");
  });
}
