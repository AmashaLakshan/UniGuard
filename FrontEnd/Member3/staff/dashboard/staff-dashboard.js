// Staff Dashboard - Real-time Database Integration
let currentStaff = null;

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();
  await loadStaffDashboard();
});

function startLiveClock() {
  updateGreeting();
  const updateClock = () => {
    updateGreeting();
    const now = new Date();
    const timeElem = document.getElementById("current-time");
    const dateElem = document.getElementById("current-date");
    if (timeElem) timeElem.textContent = now.toLocaleTimeString('en-US', { hour12: true });
    if (dateElem) {
      dateElem.textContent = now.toLocaleDateString('en-US', {
        weekday: 'short', day: '2-digit', month: 'short', year: 'numeric'
      }).toUpperCase();
    }
  };
  updateClock();
  setInterval(updateClock, 1000);
}

async function loadStaffDashboard() {
  try {
    let url = "/Uniguard/BackEnd/index.php?action=get_profile&role=Staff";
    if (window.Auth && typeof window.Auth.getCurrentUser === "function") {
      const u = window.Auth.getCurrentUser();
      if (u && (u.id || u.email)) {
        if (u.id) url += "&id=" + encodeURIComponent(u.id);
        if (u.email) url += "&email=" + encodeURIComponent(u.email);
      }
    }

    const res = await fetch(url);
    const json = await res.json();

    if (res.ok && json.status === "success" && json.data) {
      currentStaff = json.data;
      sessionStorage.setItem("uniguard_user", JSON.stringify(currentStaff));
    } else {
      const cached = sessionStorage.getItem("uniguard_user");
      if (cached) currentStaff = JSON.parse(cached);
    }
  } catch (err) {
    console.error("Failed to load staff profile:", err);
    const cached = sessionStorage.getItem("uniguard_user");
    if (cached) currentStaff = JSON.parse(cached);
  }

  populateDashboardUI(currentStaff);
  generateBarcode(currentStaff ? (currentStaff.employee_id || currentStaff.id) : null);
  await loadVehiclePassStats(currentStaff);
  loadLostFoundStats();
}

function populateDashboardUI(staff) {
  if (!staff) return;

  const fname = staff.fname || "";
  const lname = staff.lname || "";
  const fullName = (fname || lname) ? `${fname} ${lname}`.trim() : (staff.username || "Staff Member");
  const employeeId = staff.employee_id || staff.staff_id || staff.id || "--";
  const department = staff.department || staff.faculty || "University Staff";
  const designation = staff.designation || "Staff Member";
  const status = (staff.status || "Active").toUpperCase();
  const avatarUrl = staff.profile_picture || `https://ui-avatars.com/api/?name=${encodeURIComponent(fullName)}&background=2563eb&color=fff`;

  // Topbar
  const welcomeName = document.getElementById("topbar-welcome-name");
  const userName = document.getElementById("topbar-user-name");
  const topbarAvatar = document.getElementById("topbar-avatar");
  if (welcomeName) welcomeName.textContent = fname || fullName;
  if (userName) userName.textContent = fullName;
  if (topbarAvatar) topbarAvatar.src = avatarUrl;

  // Banner
  const bannerWelcome = document.getElementById("banner-welcome-text");
  if (bannerWelcome) {
    bannerWelcome.textContent = `Welcome back, ${fname || fullName}!`;
  }

  // Digital ID Card
  const idPhoto = document.getElementById("id-card-photo");
  const idName = document.getElementById("id-card-name");
  const idSub = document.getElementById("id-card-sub");
  const idStaffId = document.getElementById("id-card-staff-id");
  const idPosition = document.getElementById("id-card-position");
  const idStatus = document.getElementById("id-card-status");
  const barcodeText = document.getElementById("barcode-id-text");

  if (idPhoto) idPhoto.src = avatarUrl;
  if (idName) idName.textContent = fullName;
  if (idSub) idSub.textContent = `${department}`;
  if (idStaffId) idStaffId.textContent = employeeId;
  if (idPosition) idPosition.textContent = designation;
  if (idStatus) idStatus.textContent = status;
  if (barcodeText) barcodeText.textContent = employeeId;
}

// Generates barcode visual lines using CSS bars
function generateBarcode(code) {
  const strip = document.getElementById("barcode-strip");
  if (!strip) return;
  strip.innerHTML = "";
  const str = String(code || "UNIGUARD-STAFF");
  for (let i = 0; i < 42; i++) {
    const bar = document.createElement("span");
    const charCode = str.charCodeAt(i % str.length) || 65;
    if (charCode % 3 === 0) {
      bar.style.width = "3px";
    } else if (charCode % 2 === 0) {
      bar.style.width = "2px";
    } else {
      bar.style.width = "1px";
    }
    strip.appendChild(bar);
  }
}

async function loadVehiclePassStats(staff) {
  try {
    let url = "/Uniguard/BackEnd/index.php?action=get_vehicle_passes";
    if (staff && staff.email) {
      url += "&email=" + encodeURIComponent(staff.email);
    } else if (staff && staff.id) {
      url += "&user_id=" + encodeURIComponent(staff.id);
    }

    const res = await fetch(url);
    const json = await res.json();

    const passNumEl = document.getElementById("pass-status");
    const passLabelEl = document.getElementById("pass-status-label");
    if (!passNumEl) return;

    if (res.ok && json.status === "success" && Array.isArray(json.data)) {
      const passes = json.data;
      const approvedPasses = passes.filter(p => p.status === "Approved");
      const pendingPasses = passes.filter(p => p.status === "Pending");

      if (approvedPasses.length > 0) {
        passNumEl.textContent = approvedPasses.length;
        passNumEl.className = "stat-num green";
        if (passLabelEl) passLabelEl.textContent = "Valid";
      } else if (pendingPasses.length > 0) {
        passNumEl.textContent = pendingPasses.length;
        passNumEl.className = "stat-num orange";
        if (passLabelEl) passLabelEl.textContent = "Pending";
      } else {
        passNumEl.textContent = "0";
        passNumEl.className = "stat-num";
        if (passLabelEl) passLabelEl.textContent = "None";
      }
    } else {
      passNumEl.textContent = "0";
      if (passLabelEl) passLabelEl.textContent = "None";
    }
  } catch (err) {
    console.warn("Could not load vehicle pass stats:", err);
  }
}

function loadLostFoundStats() {
  const reportsCountEl = document.getElementById("reports-count");
  if (!reportsCountEl) return;
  try {
    const raw = localStorage.getItem("uniguard_staff_reports");
    if (raw) {
      const reports = JSON.parse(raw);
      if (Array.isArray(reports)) {
        reportsCountEl.textContent = reports.length;
        return;
      }
    }
    reportsCountEl.textContent = "0";
  } catch (e) {
    reportsCountEl.textContent = "0";
  }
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
