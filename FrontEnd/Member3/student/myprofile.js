// UniGuard - Student Profile Controller (Real-time DB Integration)
let currentUser = null;

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();
  initTabs();
  initAvatarUpload();
  initFormSubmissions();
  await loadStudentProfile();
});

function startLiveClock() {
  const updateClock = () => {
    const now = new Date();
    const timeEl = document.getElementById("current-time");
    const dateEl = document.getElementById("current-date");
    if (timeEl) timeEl.textContent = now.toLocaleTimeString('en-US', { hour12: true });
    if (dateEl) {
      dateEl.textContent = now.toLocaleDateString('en-US', {
        weekday: 'short', day: '2-digit', month: 'short', year: 'numeric'
      }).toUpperCase();
    }
  };
  updateClock();
  setInterval(updateClock, 1000);
}

function initTabs() {
  const tabs = document.querySelectorAll(".profile-tab");
  tabs.forEach(tab => {
    tab.addEventListener("click", () => {
      tabs.forEach(t => t.classList.remove("active"));
      document.querySelectorAll(".tab-content").forEach(tc => tc.classList.remove("active"));
      tab.classList.add("active");
      const target = document.getElementById("tab-" + tab.dataset.tab);
      if (target) target.classList.add("active");
    });
  });
}

async function loadStudentProfile() {
  try {
    let url = "/Uniguard/BackEnd/index.php?action=get_profile&role=Student";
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
      currentUser = json.data;
      sessionStorage.setItem("uniguard_user", JSON.stringify(currentUser));
      populateUI(currentUser);
    } else {
      // Fallback to cache if available
      const cached = sessionStorage.getItem("uniguard_user");
      if (cached) {
        currentUser = JSON.parse(cached);
        populateUI(currentUser);
      }
    }
  } catch (err) {
    console.error("Failed to load student profile:", err);
    const cached = sessionStorage.getItem("uniguard_user");
    if (cached) {
      currentUser = JSON.parse(cached);
      populateUI(currentUser);
    }
  }
}

function populateUI(user) {
  if (!user) return;

  const fname = user.fname || "";
  const lname = user.lname || "";
  const fullName = (fname || lname) ? `${fname} ${lname}`.trim() : (user.username || "Student");
  const studentId = user.index_number || user.student_id || user.id || "--";
  const faculty = user.faculty || "Faculty of Science / UCSC";
  const programme = user.programme || user.department || "Undergraduate Degree Programme";
  const email = user.email || "";
  const phone = user.phone || "";
  const status = (user.status || "ACTIVE").toUpperCase();

  // Topbar
  const topbarWelcomeName = document.getElementById("topbar-welcome-name");
  const topbarUserName = document.getElementById("topbar-user-name");
  if (topbarWelcomeName) topbarWelcomeName.textContent = fname || fullName;
  if (topbarUserName) topbarUserName.textContent = fullName;

  // Hero Card
  const heroFullName = document.getElementById("hero-fullname");
  const heroFaculty = document.getElementById("hero-faculty");
  const heroId = document.getElementById("hero-id");
  const heroStatus = document.getElementById("hero-status");
  if (heroFullName) heroFullName.textContent = fullName;
  if (heroFaculty) heroFaculty.textContent = `Undergraduate • ${faculty}`;
  if (heroId) heroId.textContent = `ID: ${studentId}`;
  if (heroStatus) heroStatus.textContent = status;

  // Form Fields
  const fieldFullName = document.getElementById("field-fullname");
  const fieldIndex = document.getElementById("field-index");
  const fieldFaculty = document.getElementById("field-faculty");
  const fieldProgramme = document.getElementById("field-programme");
  const fieldEmail = document.getElementById("field-email");
  const fieldPhone = document.getElementById("field-phone");

  if (fieldFullName) fieldFullName.value = fullName;
  if (fieldIndex) fieldIndex.value = studentId;
  if (fieldFaculty) fieldFaculty.value = faculty;
  if (fieldProgramme) fieldProgramme.value = programme;
  if (fieldEmail) fieldEmail.value = email;
  if (fieldPhone) fieldPhone.value = phone;

  // Avatar Images
  const avatarUrl = user.profile_picture || `https://ui-avatars.com/api/?name=${encodeURIComponent(fullName)}&background=2563eb&color=fff`;
  const topbarAvatar = document.getElementById("topbar-avatar");
  const heroAvatar = document.getElementById("hero-avatar");
  if (topbarAvatar) topbarAvatar.src = avatarUrl;
  if (heroAvatar) heroAvatar.src = avatarUrl;
}

function initAvatarUpload() {
  const avatarClickWrap = document.getElementById("avatarClickWrap");
  const fileInput = document.getElementById("avatarFileInput");
  if (!avatarClickWrap || !fileInput) return;

  avatarClickWrap.addEventListener("click", () => fileInput.click());

  fileInput.addEventListener("change", async () => {
    const file = fileInput.files[0];
    if (!file) return;

    if (!file.type.startsWith("image/")) {
      showAlert("detailsAlert", "error", "Please select a valid image file (PNG, JPG, WEBP).");
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      showAlert("detailsAlert", "error", "Image file size should be less than 5MB.");
      return;
    }

    const reader = new FileReader();
    reader.onload = async (e) => {
      const base64Data = e.target.result;

      // Temporary local preview
      const topbarAvatar = document.getElementById("topbar-avatar");
      const heroAvatar = document.getElementById("hero-avatar");
      if (topbarAvatar) topbarAvatar.src = base64Data;
      if (heroAvatar) heroAvatar.src = base64Data;

      try {
        const payload = {
          role: "Student",
          id: currentUser ? currentUser.id : null,
          email: currentUser ? currentUser.email : null,
          profile_picture: base64Data
        };

        const res = await fetch("/Uniguard/BackEnd/index.php?action=update_profile", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(payload)
        });

        const result = await res.json();
        if (res.ok && result.status === "success") {
          if (currentUser) {
            currentUser.profile_picture = base64Data;
            sessionStorage.setItem("uniguard_user", JSON.stringify(currentUser));
          }
          showAlert("detailsAlert", "success", "Profile picture updated successfully!");
        } else {
          showAlert("detailsAlert", "error", result.message || "Failed to save profile picture.");
        }
      } catch (err) {
        console.error("Failed to upload profile picture:", err);
        showAlert("detailsAlert", "error", "Network error updating profile picture.");
      }
    };
    reader.readAsDataURL(file);
  });
}

function initFormSubmissions() {
  // Details form
  const detailsForm = document.getElementById("profileDetailsForm");
  if (detailsForm) {
    detailsForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const btn = document.getElementById("btnSaveDetails");
      if (btn) btn.disabled = true;

      try {
        const payload = {
          role: "Student",
          id: currentUser ? currentUser.id : null,
          email: document.getElementById("field-email").value.trim(),
          phone: document.getElementById("field-phone").value.trim()
        };

        const res = await fetch("/Uniguard/BackEnd/index.php?action=update_profile", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(payload)
        });

        const result = await res.json();
        if (res.ok && result.status === "success") {
          if (currentUser) {
            currentUser.email = payload.email;
            currentUser.phone = payload.phone;
            sessionStorage.setItem("uniguard_user", JSON.stringify(currentUser));
          }
          showAlert("detailsAlert", "success", "Contact details updated successfully!");
        } else {
          showAlert("detailsAlert", "error", result.message || "Could not update contact details.");
        }
      } catch (err) {
        showAlert("detailsAlert", "error", "Network error updating profile details.");
      } finally {
        if (btn) btn.disabled = false;
      }
    });
  }

  // Password form
  const passForm = document.getElementById("changePasswordForm");
  if (passForm) {
    passForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const currentPassword = document.getElementById("currentPassword").value;
      const newPassword = document.getElementById("newPassword").value;
      const confirmPassword = document.getElementById("confirmPassword").value;

      if (!currentPassword) {
        showAlert("passwordAlert", "error", "Current password is required.");
        return;
      }
      if (newPassword.length < 8) {
        showAlert("passwordAlert", "error", "New password must be at least 8 characters.");
        return;
      }
      if (newPassword !== confirmPassword) {
        showAlert("passwordAlert", "error", "New passwords do not match.");
        return;
      }

      const btn = document.getElementById("btnUpdatePassword");
      if (btn) btn.disabled = true;

      try {
        const payload = {
          role: "Student",
          id: currentUser ? currentUser.id : null,
          email: currentUser ? currentUser.email : null,
          currentPassword: currentPassword,
          newPassword: newPassword,
          confirmPassword: confirmPassword
        };

        const res = await fetch("/Uniguard/BackEnd/index.php?action=update_profile", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(payload)
        });

        const result = await res.json();
        if (res.ok && result.status === "success") {
          showAlert("passwordAlert", "success", "Password updated successfully!");
          passForm.reset();
        } else {
          showAlert("passwordAlert", "error", result.message || "Failed to update password.");
        }
      } catch (err) {
        showAlert("passwordAlert", "error", "Network error updating password.");
      } finally {
        if (btn) btn.disabled = false;
      }
    });
  }
}

function showAlert(elementId, type, message) {
  const el = document.getElementById(elementId);
  if (!el) return;
  el.className = `form-alert ${type}`;
  el.textContent = message;
  el.style.display = "block";
  setTimeout(() => {
    el.style.display = "none";
  }, 5000);
}
