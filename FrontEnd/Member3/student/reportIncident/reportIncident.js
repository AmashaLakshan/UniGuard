// ==========================================
// STUDENT EMERGENCY CONTACT - REAL-TIME DB
// Syncs topbar user profile & loads active CSO/OIC security contacts from DB.
// ==========================================
const API_BASE = "/Uniguard/BackEnd/index.php";

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();
  await Promise.all([
    loadStudentProfile(),
    loadEmergencyOfficers()
  ]);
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

async function loadStudentProfile() {
  let user = null;
  try {
    let url = `${API_BASE}?action=get_profile&role=Student`;
    if (window.Auth && typeof window.Auth.getCurrentUser === "function") {
      const u = window.Auth.getCurrentUser();
      if (u && String(u.role || "").toLowerCase() === "student") {
        if (u.id) url += "&id=" + encodeURIComponent(u.id);
        if (u.email) url += "&email=" + encodeURIComponent(u.email);
      }
    }
    const res = await fetch(url);
    const json = await res.json();
    if (res.ok && json.status === "success" && json.data) {
      user = json.data;
      sessionStorage.setItem("uniguard_user", JSON.stringify(user));
    }
  } catch (e) {}

  if (!user) {
    try { user = JSON.parse(sessionStorage.getItem("uniguard_user") || "null"); } catch (e) {}
  }
  if (!user) return;

  const fullName = [user.fname, user.lname].filter(Boolean).join(" ") || user.username || "Student";
  const firstName = user.fname || fullName.split(" ")[0] || "Student";

  const wEl = document.getElementById("topbar-welcome-name");
  const uEl = document.getElementById("topbar-user-name");
  const aEl = document.getElementById("topbar-avatar");
  if (wEl) wEl.textContent = firstName;
  if (uEl) uEl.textContent = fullName;
  if (aEl && user.profile_picture) aEl.src = user.profile_picture;
}

async function loadEmergencyOfficers() {
  const grid = document.getElementById("live-officers-grid");
  if (!grid) return;

  try {
    const res = await fetch(`${API_BASE}?action=get_emergency_contacts`);
    const json = await res.json();
    if (res.ok && json.status === "success" && Array.isArray(json.data) && json.data.length > 0) {
      grid.innerHTML = json.data.map((o) => {
        const cleanTel = String(o.phone || "").replace(/[^0-9+]/g, "");
        return `
          <div class="quickdial-card">
            <div class="quickdial-card-icon"><i class="fa-solid fa-user-shield"></i></div>
            <h4>${escapeHtml(o.name)}</h4>
            <p>${escapeHtml(o.role)} &bull; ${escapeHtml(o.sector || "Campus")}</p>
            <div class="quickdial-number">${escapeHtml(o.phone)}</div>
            <a href="tel:${escapeHtml(cleanTel)}" class="quickdial-call"><i class="fa-solid fa-phone"></i> Call Officer</a>
          </div>
        `;
      }).join("");
    } else {
      grid.innerHTML = `<p style="color:#94a3b8; font-size:0.85rem;">No officer phone numbers registered yet. Please call the 24/7 Control Room above.</p>`;
    }
  } catch (err) {
    console.error("Failed to load emergency officers:", err);
    grid.innerHTML = `<p style="color:#94a3b8; font-size:0.85rem;">Unable to load officer directory. Please use the 24/7 Control Room number above.</p>`;
  }
}

function escapeHtml(str) {
  return String(str ?? "").replace(/[&<>'"]/g, (t) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "'": "&#39;", '"': "&quot;" }[t] || t));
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
