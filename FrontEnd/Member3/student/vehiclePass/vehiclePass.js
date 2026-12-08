// Real-Time Vehicle Pass Management (Student Portal)
let userPasses = [];
let activeOrLatestPass = null;
let currentUser = null;

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();

  if (window.Auth) {
    currentUser = window.Auth.getCurrentUser();
    if (!currentUser && typeof window.Auth.checkAuth === "function") {
      currentUser = await window.Auth.checkAuth();
    }
  }

  if (!currentUser) {
    const cached = sessionStorage.getItem("uniguard_user");
    if (cached) {
      try { currentUser = JSON.parse(cached); } catch (e) {}
    }
  }

  // Always sync with live database if possible
  try {
    let profileUrl = "/Uniguard/BackEnd/index.php?action=get_profile&role=Student";
    if (currentUser && currentUser.id) profileUrl += "&id=" + encodeURIComponent(currentUser.id);
    else if (currentUser && currentUser.email) profileUrl += "&email=" + encodeURIComponent(currentUser.email);
    const pRes = await fetch(profileUrl);
    const pJson = await pRes.json();
    if (pRes.ok && pJson.status === "success" && pJson.data) {
      currentUser = pJson.data;
      sessionStorage.setItem("uniguard_user", JSON.stringify(currentUser));
    }
  } catch (e) {
    console.warn("Could not refresh live profile in vehicle pass page:", e);
  }

  // Update topbar user name and avatar
  if (currentUser) {
    const welcomeName = document.querySelector(".welcome-name");
    const userName = document.querySelector(".user-name");
    const fullName = `${currentUser.fname || ''} ${currentUser.lname || ''}`.trim() || currentUser.username || "Student";
    if (welcomeName) welcomeName.textContent = currentUser.fname || fullName;
    if (userName) userName.textContent = fullName;

    const avatarUrl = currentUser.profile_picture || `https://ui-avatars.com/api/?name=${encodeURIComponent(fullName)}&background=2563eb&color=fff`;
    const avatarImgs = document.querySelectorAll("#topbar-avatar, .user-profile img.avatar");
    avatarImgs.forEach(img => {
      img.src = avatarUrl;
    });
  }

  await loadPassData();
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

async function loadPassData() {
  try {
    let url = "/Uniguard/BackEnd/index.php?action=get_vehicle_passes";
    if (currentUser && currentUser.email) {
      url += `&email=${encodeURIComponent(currentUser.email)}`;
    } else if (currentUser && currentUser.id) {
      url += `&user_id=${encodeURIComponent(currentUser.id)}`;
    }

    const res = await fetch(url);
    const data = await res.json();

    if (res.ok && data.status === "success" && Array.isArray(data.data)) {
      userPasses = data.data;
    } else {
      userPasses = [];
    }

    renderCurrentPass();
    renderPassTable();
  } catch (err) {
    console.error("Failed to load vehicle pass data:", err);
    userPasses = [];
    renderCurrentPass();
    renderPassTable();
  }
}

function renderCurrentPass() {
  const wrap = document.getElementById("current-pass-wrap");
  if (!wrap) return;

  // Look for an Approved active night or standard pass first, else look for Pending
  const approvedNightPass = userPasses.find(p => p.pass_type === "night" && p.status === "Approved");
  const approvedStandardPass = userPasses.find(p => p.pass_type !== "night" && p.status === "Approved");
  const pendingNightPass = userPasses.find(p => p.pass_type === "night" && p.status === "Pending");
  const pendingStandardPass = userPasses.find(p => p.pass_type !== "night" && p.status === "Pending");

  const approvedPass = approvedNightPass || approvedStandardPass;
  const pendingPass = pendingNightPass || pendingStandardPass;

  if (approvedPass) {
    activeOrLatestPass = approvedPass;
    const isNight = approvedPass.pass_type === "night";

    const headerBg = isNight 
      ? "linear-gradient(135deg, #0f172a, #1e1b4b)" 
      : "linear-gradient(135deg, #1d4ed8, #2563eb)";
    const borderColor = isNight ? "#6366f1" : "#3b82f6";
    const titleIcon = isNight ? "fa-moon" : "fa-id-card";
    const titleText = isNight 
      ? `OFFICIAL NIGHT VEHICLE PASS &bull; ${escapeHtml(approvedPass.pass_code)}`
      : `OFFICIAL VEHICLE PASS &bull; ${escapeHtml(approvedPass.pass_code)}`;

    wrap.innerHTML = `
      <div class="pass-card" style="box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15); border: 2px solid ${borderColor};">
        <div class="pass-card-header" style="background: ${headerBg};">
          <h4><i class="fa-solid ${titleIcon}"></i> ${titleText}</h4>
          <div style="display:flex; gap:6px; align-items:center;">
            ${isNight ? `<span style="background:#4338ca; color:#ffffff; font-weight:700; padding:4px 10px; border-radius:20px; font-size:0.75rem;"><i class="fa-solid fa-building-shield"></i> ${escapeHtml(approvedPass.sector || 'Sector Access')}</span>` : ''}
            <span class="status-badge active" style="background:#10b981; color:#ffffff; font-weight:700; padding:4px 10px; border-radius:20px; font-size:0.75rem;">ACTIVE</span>
          </div>
        </div>

        <!-- BARCODE SECTION -->
        <div class="pass-barcode-container">
          <canvas id="studentBarcodeCanvas" style="max-width:100%; height:auto; display:block; margin:0 auto;"></canvas>
          <div class="pass-barcode-code">${escapeHtml(approvedPass.barcode || approvedPass.pass_code)}</div>
        </div>

        <div class="pass-card-body">
          <div class="info-item"><span>Vehicle Number</span><p style="color:#1e3a8a; font-size:1.1rem; font-weight:800;">${escapeHtml(approvedPass.vehicle_number)}</p></div>
          <div class="info-item"><span>Vehicle Type</span><p>${escapeHtml(approvedPass.vehicle_type)}</p></div>
          <div class="info-item"><span>Permit Scope</span><p style="font-weight:700; color:${isNight ? '#4338ca' : '#047857'};">${isNight ? 'Night Sector Permit' : 'General Campus Permit'}</p></div>
          ${isNight ? `
            <div class="info-item"><span>Approved Sector</span><p style="font-weight:700; color:#1e1b4b;">${escapeHtml(approvedPass.sector || 'N/A')}</p></div>
            <div class="info-item"><span>Valid Night Window</span><p style="font-size:0.85rem; font-weight:600; color:#334155;">${approvedPass.night_start_time ? approvedPass.night_start_time.split(' ')[0] : ''} (${approvedPass.night_start_time ? approvedPass.night_start_time.split(' ')[1].substring(0,5) : '20:00'} - ${approvedPass.night_end_time ? approvedPass.night_end_time.split(' ')[1].substring(0,5) : '06:00'})</p></div>
            <div class="info-item"><span>Pass Expiry</span><p style="font-size:0.85rem; font-weight:700; color:#b91c1c;"><i class="fa-solid fa-clock"></i> ${approvedPass.expire_date || 'Expires in 3 days'} (Max 3 Days)</p></div>
          ` : `
            <div class="info-item"><span>Issued Date</span><p>${approvedPass.issued_date || 'N/A'}</p></div>
            <div class="info-item"><span>Expire Date</span><p>${approvedPass.expire_date || 'N/A'}</p></div>
          `}
          <div class="info-item"><span>Pass Holder</span><p>${escapeHtml(approvedPass.requester_name)}</p></div>
          <div class="info-item"><span>Index Number</span><p>${escapeHtml(approvedPass.reg_staff_id || 'N/A')}</p></div>
        </div>

        <div class="pass-card-actions">
          <button class="btn-primary" onclick="downloadVehiclePassPdf()" style="cursor:pointer; display:inline-flex; align-items:center; gap:8px; ${isNight ? 'background: linear-gradient(135deg, #1e1b4b, #312e81); border:none;' : ''}">
            <i class="fa-solid fa-file-pdf"></i> Download / Print ${isNight ? 'Night Pass' : 'Pass'} (PDF)
          </button>
        </div>
      </div>
    `;

    // Render Barcode
    const canvas = document.getElementById("studentBarcodeCanvas");
    if (canvas && typeof JsBarcode === "function") {
      try {
        JsBarcode(canvas, approvedPass.barcode || approvedPass.pass_code, {
          format: "CODE128",
          lineColor: "#0f172a",
          width: 2.2,
          height: 60,
          displayValue: false,
          margin: 6
        });
      } catch (err) {
        console.error("JsBarcode error:", err);
      }
    }
  } else if (pendingPass) {
    activeOrLatestPass = pendingPass;
    const isNight = pendingPass.pass_type === "night";

    wrap.innerHTML = `
      <div class="pass-card" style="box-shadow: 0 4px 14px rgba(245, 158, 11, 0.15); border: 2px solid #f59e0b;">
        <div class="pass-card-header" style="background: ${isNight ? 'linear-gradient(135deg, #1e1b4b, #b45309)' : 'linear-gradient(135deg, #d97706, #f59e0b)'};">
          <h4><i class="fa-solid ${isNight ? 'fa-moon' : 'fa-clock-rotate-left'}"></i> ${isNight ? 'NIGHT VEHICLE PASS REQUEST UNDER REVIEW' : 'VEHICLE PASS REQUEST UNDER REVIEW'}</h4>
          <span style="background:#ffffff; color:#b45309; font-weight:700; padding:4px 10px; border-radius:20px; font-size:0.75rem;">PENDING REVIEW</span>
        </div>
        <div class="pass-card-body">
          <div class="info-item"><span>Request Code</span><p style="color:#b45309; font-weight:800;">${escapeHtml(pendingPass.pass_code)}</p></div>
          <div class="info-item"><span>Vehicle Number</span><p style="color:#0f172a; font-weight:700;">${escapeHtml(pendingPass.vehicle_number)}</p></div>
          <div class="info-item"><span>Vehicle Type</span><p>${escapeHtml(pendingPass.vehicle_type)}</p></div>
          ${isNight ? `<div class="info-item"><span>Target Sector</span><p style="font-weight:700; color:#4338ca;">${escapeHtml(pendingPass.sector || 'Assigned Sector')}</p></div>` : ''}
          <div class="info-item"><span>Submitted Date</span><p>${pendingPass.created_at ? pendingPass.created_at.split(' ')[0] : 'Today'}</p></div>
        </div>
        <div style="padding: 1rem 1.25rem; background: #fffbeb; border-top: 1px solid #fef3c7; color: #92400e; font-size: 0.85rem; display: flex; align-items: center; gap: 8px;">
          <i class="fa-solid fa-circle-info" style="font-size: 1.1rem;"></i>
          <span>${isNight ? `Your night vehicle pass request is currently awaiting review by the <strong>${escapeHtml(pendingPass.sector || 'Sector')}</strong> Officer In Charge (OIC).` : 'Your vehicle pass request is currently being reviewed by University Management. You will receive your official barcode pass here once approved.'}</span>
        </div>
      </div>
    `;
  } else {
    activeOrLatestPass = null;
    wrap.innerHTML = `
      <div class="pass-card-empty">
        <i class="fa-solid fa-car-burst"></i>
        <p>You do not have an active vehicle pass. Submit a request above to obtain one.</p>
      </div>
    `;
  }
}

function renderPassTable() {
  const tbody = document.getElementById("pass-table-body");
  if (!tbody) return;
  tbody.innerHTML = "";

  if (userPasses.length === 0) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding: 2rem; color: #94a3b8;">No vehicle pass history found.</td></tr>`;
    return;
  }

  userPasses.forEach(p => {
    const status = p.status || "Pending";
    let statusClass = "pending";
    if (status === "Approved") statusClass = "active";
    else if (status === "Rejected") statusClass = "expired";

    const isNight = p.pass_type === "night";

    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td class="officer-name"><strong>${escapeHtml(p.vehicle_number)}</strong> <small style="color:#64748b; font-weight:normal;">(${escapeHtml(p.pass_code)})</small></td>
      <td>
        <span style="display:inline-flex; align-items:center; gap:4px; font-weight:600; font-size:0.8rem; padding:2px 8px; border-radius:12px; background:${isNight ? '#e0e7ff; color:#3730a3;' : '#e2e8f0; color:#334155;'}">
          <i class="fa-solid ${isNight ? 'fa-moon' : 'fa-car'}"></i> ${isNight ? 'Night Pass' : 'Standard'}
        </span>
      </td>
      <td>${isNight ? `<strong>${escapeHtml(p.sector || 'N/A')}</strong>` : 'Campus-wide'}</td>
      <td>${p.issued_date || (p.created_at ? p.created_at.split(' ')[0] : '-')}</td>
      <td>${isNight ? (p.night_end_time ? p.night_end_time.substring(0, 16) : 'Overnight') : (p.expire_date || '-')}</td>
      <td>
        <span class="status-badge ${statusClass}">${status}</span>
        ${status === 'Approved' ? `
          <button onclick="downloadSpecificPassPdf(${p.id})" title="Download Pass PDF" style="margin-left:8px; background:none; border:none; color:#2563eb; cursor:pointer; font-size:0.95rem;">
            <i class="fa-solid fa-download"></i>
          </button>
        ` : ''}
      </td>
    `;
    tbody.appendChild(tr);
  });
}

function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) modal.classList.add("active");
}

function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) modal.classList.remove("active");
}

function openRequestModal(type = "standard") {
  const form = document.getElementById("requestForm");
  if (form) form.reset();

  const passTypeInput = document.getElementById("pass-type");
  if (passTypeInput) passTypeInput.value = type;

  const nightFields = document.getElementById("night-pass-fields");
  const modalTitle = document.getElementById("requestModalTitle");
  const errorEl = document.getElementById("modalErrorMessage");

  if (errorEl) {
    errorEl.style.display = "none";
    errorEl.textContent = "";
  }

  if (type === "night") {
    if (nightFields) nightFields.style.display = "block";
    if (modalTitle) modalTitle.innerHTML = '<i class="fa-solid fa-moon"></i> Request Night Vehicle Pass';
    const dateInput = document.getElementById("night-date");
    const expireInput = document.getElementById("night-expire-date");
    const todayStr = new Date().toISOString().split('T')[0];
    if (dateInput) {
      if (!dateInput.value) dateInput.value = todayStr;
      dateInput.min = todayStr;
      dateInput.onchange = updateNightExpireLimits;
    }
    updateNightExpireLimits();
  } else {
    if (nightFields) nightFields.style.display = "none";
    if (modalTitle) modalTitle.innerHTML = '<i class="fa-solid fa-car-side"></i> Request Vehicle Pass';
  }

  openModal("requestModal");
}

function updateNightExpireLimits() {
  const dateInput = document.getElementById("night-date");
  const expireInput = document.getElementById("night-expire-date");
  if (!dateInput || !expireInput) return;

  const baseDate = dateInput.value ? new Date(dateInput.value) : new Date();
  const maxDate = new Date(baseDate);
  maxDate.setDate(maxDate.getDate() + 3);

  const baseStr = baseDate.toISOString().split('T')[0];
  const maxStr = maxDate.toISOString().split('T')[0];

  expireInput.min = baseStr;
  expireInput.max = maxStr;
  if (!expireInput.value || expireInput.value < baseStr || expireInput.value > maxStr) {
    expireInput.value = maxStr;
  }
}

async function handleRequestSubmit(event) {
  event.preventDefault();

  const passType = document.getElementById("pass-type").value || "standard";
  const vehicleNo = document.getElementById("vehicle-number").value.trim();
  const vehicleType = document.getElementById("vehicle-type").value;
  const reason = document.getElementById("pass-reason").value.trim();
  const errorEl = document.getElementById("modalErrorMessage");

  if (errorEl) {
    errorEl.style.display = "none";
    errorEl.textContent = "";
  }

  if (!vehicleNo) {
    if (errorEl) {
      errorEl.textContent = "Please enter a valid vehicle number.";
      errorEl.style.display = "block";
    }
    return;
  }

  let sectorVal = "";
  let nightDateVal = "";
  let nightStartVal = "";
  let nightEndVal = "";

  if (passType === "night") {
    const sectorEl = document.getElementById("pass-sector");
    sectorVal = sectorEl ? sectorEl.value.trim() : "";
    if (!sectorVal) {
      if (errorEl) {
        errorEl.textContent = "Selecting a Target Sector is MANDATORY for Night Vehicle Pass requests.";
        errorEl.style.display = "block";
      }
      return;
    }

    const dateEl = document.getElementById("night-date");
    const startEl = document.getElementById("night-start-time");
    const endEl = document.getElementById("night-end-time");
    const expireEl = document.getElementById("night-expire-date");

    nightDateVal = dateEl ? dateEl.value : "";
    nightStartVal = startEl ? startEl.value : "20:00";
    nightEndVal = endEl ? endEl.value : "06:00";
    const nightExpireVal = expireEl ? expireEl.value : "";

    // Validation: Expiry date cannot be more than 3 days from night date
    if (nightDateVal && nightExpireVal) {
      const startD = new Date(nightDateVal);
      const expD = new Date(nightExpireVal);
      const diffDays = Math.ceil((expD - startD) / (1000 * 60 * 60 * 24));
      if (diffDays < 0) {
        if (errorEl) {
          errorEl.textContent = "Expiry date cannot be earlier than the visit date.";
          errorEl.style.display = "block";
        }
        return;
      }
      if (diffDays > 3) {
        if (errorEl) {
          errorEl.textContent = "Night vehicle passes are valid for a MAXIMUM of 3 days. Please select an expiry date within 3 days.";
          errorEl.style.display = "block";
        }
        return;
      }
    }
  }

  const payload = {
    vehicle_number: vehicleNo,
    vehicle_type: vehicleType,
    purpose: reason || (passType === "night" ? "Late-night academic access" : "Daily Academic Commute"),
    pass_type: passType,
    sector: sectorVal || null,
    night_date: nightDateVal || null,
    night_start_time: nightStartVal || null,
    night_end_time: nightEndVal || null,
    expire_date: passType === "night" ? (document.getElementById("night-expire-date") ? document.getElementById("night-expire-date").value : null) : null,
    requester_role: "student",
    requester_name: currentUser ? (currentUser.fname ? `${currentUser.fname} ${currentUser.lname || ''}`.trim() : currentUser.name) : "Student",
    requester_email: currentUser ? currentUser.email : "",
    requester_phone: currentUser ? currentUser.phone : "",
    reg_staff_id: currentUser ? (currentUser.index_number || currentUser.id) : ""
  };

  try {
    const response = await fetch("/Uniguard/BackEnd/index.php?action=request_vehicle_pass", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload)
    });

    const data = await response.json();

    if (response.ok && data.status === "success") {
      closeModal("requestModal");
      alert(data.message || (passType === "night" 
        ? `Night vehicle pass request submitted successfully for sector ${sectorVal}. It is awaiting OIC approval.`
        : "Your vehicle pass request has been submitted for University Management approval."));
      await loadPassData();
    } else {
      const message = data.message || "Failed to submit vehicle pass request.";
      if (errorEl) {
        errorEl.textContent = message;
        errorEl.style.display = "block";
      } else {
        alert(message);
      }
    }
  } catch (err) {
    console.error("Vehicle pass request error:", err);
    if (errorEl) {
      errorEl.textContent = "Network error. Please try again.";
      errorEl.style.display = "block";
    } else {
      alert("Network error. Please try again.");
    }
  }
}

function downloadSpecificPassPdf(passId) {
  const target = userPasses.find(p => p.id == passId);
  if (target) {
    generatePdf(target);
  }
}

function downloadVehiclePassPdf() {
  if (activeOrLatestPass && activeOrLatestPass.status === "Approved") {
    generatePdf(activeOrLatestPass);
  } else {
    alert("No active approved vehicle pass available to download.");
  }
}

function generatePdf(pass) {
  try {
    const jsPdfClass = (window.jspdf && window.jspdf.jsPDF) ? window.jspdf.jsPDF : window.jsPDF;
    if (!jsPdfClass) {
      alert("PDF library is loading. Please try again in a moment.");
      return;
    }

    // Generate temporary barcode image if canvas not visible
    let barcodeImg = null;
    try {
      const tempCanvas = document.createElement("canvas");
      JsBarcode(tempCanvas, pass.barcode || pass.pass_code, {
        format: "CODE128",
        lineColor: "#0f172a",
        width: 2.2,
        height: 60,
        displayValue: false,
        margin: 4
      });
      barcodeImg = tempCanvas.toDataURL("image/png");
    } catch (e) {
      console.warn("Barcode rendering fallback:", e);
    }

    // Create 100mm x 150mm card
    const doc = new jsPdfClass({
      orientation: "portrait",
      unit: "mm",
      format: [100, 150]
    });

    const isNight = pass.pass_type === "night";

    // Card background & rounded border
    doc.setFillColor(255, 255, 255);
    doc.setDrawColor(isNight ? 67 : 37, isNight ? 56 : 99, isNight ? 202 : 169); // #4338ca vs #2563a9
    doc.setLineWidth(0.8);
    doc.roundedRect(6, 6, 88, 138, 4, 4, "FD");

    // Header Band
    doc.setFillColor(isNight ? 15 : 30, isNight ? 23 : 58, isNight ? 42 : 138); // #0f172a vs #1e3a8a
    doc.roundedRect(6, 6, 88, 20, 4, 4, "F");
    doc.rect(6, 20, 88, 6, "F"); // Fill bottom rounded corners of the top band

    // Header Title
    doc.setFont("helvetica", "bold");
    doc.setFontSize(10);
    doc.setTextColor(255, 255, 255);
    doc.text("UNIGUARD SECURITY MANAGEMENT", 50, 14, { align: "center" });

    doc.setFontSize(7.5);
    doc.setTextColor(isNight ? 224 : 191, isNight ? 231 : 219, isNight ? 255 : 254);
    doc.text(isNight ? "OFFICIAL NIGHT VEHICLE PASS" : "UNIVERSITY OF COLOMBO • OFFICIAL VEHICLE PASS", 50, 20, { align: "center" });

    // Vehicle Plate Display (Large & Clear)
    doc.setFillColor(241, 245, 249); // #f1f5f9
    doc.setDrawColor(203, 213, 225);
    doc.setLineWidth(0.4);
    doc.roundedRect(12, 30, 76, 15, 2, 2, "FD");

    doc.setFont("helvetica", "bold");
    doc.setFontSize(14);
    doc.setTextColor(15, 23, 42); // #0f172a
    doc.text(pass.vehicle_number, 50, 40, { align: "center" });

    // Barcode Section
    if (barcodeImg) {
      doc.addImage(barcodeImg, "PNG", 14, 48, 72, 16);
    }

    doc.setFont("courier", "bold");
    doc.setFontSize(9);
    doc.setTextColor(30, 41, 59);
    doc.text(pass.barcode || pass.pass_code, 50, 68, { align: "center" });

    // Divider Line
    doc.setDrawColor(226, 232, 240);
    doc.setLineWidth(0.3);
    doc.line(12, 72, 88, 72);

    // Metadata Details
    const drawRow = (label, value, y) => {
      doc.setFont("helvetica", "bold");
      doc.setFontSize(7.5);
      doc.setTextColor(100, 116, 139); // #64748b
      doc.text(label, 12, y);

      doc.setFont("helvetica", "bold");
      doc.setFontSize(8);
      doc.setTextColor(15, 23, 42); // #0f172a

      const maxValWidth = 46;
      let displayVal = String(value || "N/A");
      if (doc.getTextWidth(displayVal) > maxValWidth) {
        while (doc.getTextWidth(displayVal + "...") > maxValWidth && displayVal.length > 0) {
          displayVal = displayVal.slice(0, -1);
        }
        displayVal += "...";
      }
      doc.text(displayVal, 88, y, { align: "right" });
    };

    drawRow("PERMIT TYPE", isNight ? "NIGHT PASS" : "STANDARD PASS", 78);
    if (isNight) {
      drawRow("TARGET SECTOR", pass.sector || "N/A", 83);
      drawRow("PERMITTED FROM", pass.night_start_time || "20:00", 89);
      drawRow("VALID UNTIL", pass.night_end_time || "06:00", 95);
      drawRow("EXPIRES ON (MAX 3D)", pass.expire_date || "3 Days Max", 101);
      drawRow("HOLDER NAME", pass.requester_name || "Student", 107);
      drawRow("INDEX / ID", pass.reg_staff_id || "N/A", 113);
      drawRow("VEHICLE TYPE", pass.vehicle_type || "Car", 119);
      drawRow("STATUS", "AUTHORIZED NIGHT ENTRY", 125);
    } else {
      drawRow("PASS CODE", pass.pass_code, 79);
      drawRow("HOLDER NAME", pass.requester_name || "Student", 86);
      drawRow("ROLE / CATEGORY", (pass.requester_role || "STUDENT").toUpperCase(), 93);
      drawRow("INDEX NUMBER", pass.reg_staff_id || "N/A", 100);
      drawRow("VEHICLE TYPE", pass.vehicle_type || "Car", 107);
      drawRow("ISSUED DATE", pass.issued_date || "N/A", 114);
      drawRow("EXPIRES ON", pass.expire_date || "N/A", 121);
      drawRow("STATUS", "AUTHORIZED & ACTIVE", 128);
    }

    // Footer Security Notice
    doc.setFont("helvetica", "normal");
    doc.setFontSize(6);
    doc.setTextColor(148, 163, 184);
    doc.text(isNight ? "AUTHORIZED BY SECTOR OIC • DISPLAY ON VEHICLE AT NIGHT" : "VERIFIED BY UNIVERSITY MANAGEMENT • MUST BE DISPLAYED ON VEHICLE", 50, 138, { align: "center" });

    // Save File
    doc.save(`${isNight ? 'Night_Vehicle_Pass' : 'Vehicle_Pass'}_${pass.pass_code}.pdf`);
  } catch (err) {
    console.error("PDF generation error:", err);
    alert("Could not generate PDF pass. Please try printing via your browser.");
  }
}

function escapeHtml(str) {
  if (!str) return "";
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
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
