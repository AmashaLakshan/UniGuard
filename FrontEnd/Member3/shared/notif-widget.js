// ==========================================
// SHARED NOTIFICATION BELL DROPDOWN (REAL-TIME)
// Click the bell icon in the topbar to open a
// small dropdown right there — no separate
// notifications page needed.
// ==========================================
(function () {
  let NOTIFS = [];
  const ICONS = {
    info: "fa-circle-info",
    alert: "fa-triangle-exclamation",
    success: "fa-circle-check",
    warning: "fa-shield-halved"
  };

  const isStaff = window.location.pathname.toLowerCase().includes('/staff');
  const storageKey = isStaff ? "uniguard_staff_read_notifs" : "uniguard_student_read_notifs";

  function getStoredReadIds() {
    try {
      return JSON.parse(localStorage.getItem(storageKey) || "[]");
    } catch (e) {
      return [];
    }
  }

  function setStoredReadIds(ids) {
    try {
      localStorage.setItem(storageKey, JSON.stringify(ids));
    } catch (e) {}
  }

  function init() {
    updateGreeting();
    const bell = document.querySelector(".notification-icon");
    if (!bell) return;

    // Check if panel already exists
    let panel = bell.querySelector(".uniguard-notif-panel");
    if (!panel) {
      panel = document.createElement("div");
      panel.className = "uniguard-notif-panel";
      panel.innerHTML =
        '<div class="uniguard-notif-head">' +
          "<span>Notifications</span>" +
          '<button type="button" class="uniguard-notif-markread">Mark all read</button>' +
        "</div>" +
        '<div class="uniguard-notif-list"></div>';
      bell.appendChild(panel);
    }

    const list = panel.querySelector(".uniguard-notif-list");
    const badge = bell.querySelector(".badge");

    function render() {
      const readIds = getStoredReadIds();
      const unread = NOTIFS.filter((n) => !readIds.includes(String(n.id))).length;
      if (badge) {
        badge.textContent = unread;
        badge.style.display = unread > 0 ? "inline-block" : "none";
      }

      // Also update any stats card with id "notif-count" if on dashboard
      const dashboardNotifCount = document.getElementById("notif-count");
      if (dashboardNotifCount) {
        dashboardNotifCount.textContent = unread;
      }

      if (!NOTIFS.length) {
        list.innerHTML = '<div class="uniguard-notif-empty"><i class="fa-regular fa-bell-slash"></i>You\'re all caught up.</div>';
        return;
      }

      list.innerHTML = NOTIFS.map((n) => {
        const isRead = readIds.includes(String(n.id));
        return (
          '<div class="uniguard-notif-item ' + (isRead ? "" : "unread") + '" data-id="' + n.id + '">' +
            '<div class="uniguard-notif-icon ' + (n.type || "info") + '"><i class="fa-solid ' + (ICONS[n.type] || "fa-bell") + '"></i></div>' +
            '<div class="uniguard-notif-body">' +
              '<div class="uniguard-notif-title-row"><span>' + escapeHtml(n.title) + "</span><span class=\"uniguard-notif-time\">" + escapeHtml(n.time || "") + "</span></div>" +
              "<p>" + escapeHtml(n.message) + "</p>" +
            "</div>" +
            (!isRead ? '<span class="uniguard-notif-dot"></span>' : "") +
          "</div>"
        );
      }).join("");

      // Clicking individual notif marks it as read
      list.querySelectorAll(".uniguard-notif-item").forEach(item => {
        item.addEventListener("click", () => {
          const id = item.getAttribute("data-id");
          if (id) {
            const currentRead = getStoredReadIds();
            if (!currentRead.includes(String(id))) {
              currentRead.push(String(id));
              setStoredReadIds(currentRead);
              render();
            }
          }
        });
      });
    }

    async function fetchNotifications() {
      try {
        let url = isStaff 
          ? "/Uniguard/BackEnd/index.php?action=get_staff_notifications" 
          : "/Uniguard/BackEnd/index.php?action=get_student_notifications";
        let user = null;
        if (window.Auth && typeof window.Auth.getCurrentUser === "function") {
          user = window.Auth.getCurrentUser();
        }
        if (!user) {
          const cached = sessionStorage.getItem("uniguard_user");
          if (cached) user = JSON.parse(cached);
        }
        if (user && user.email) {
          url += "&email=" + encodeURIComponent(user.email);
        } else if (user && user.id) {
          url += "&user_id=" + encodeURIComponent(user.id);
        }

        const res = await fetch(url);
        const json = await res.json();
        if (json && json.status === "success" && Array.isArray(json.data)) {
          NOTIFS = json.data;
          render();
        }
      } catch (err) {
        console.warn("Could not fetch notifications:", err);
      }
    }

    fetchNotifications();
    setInterval(fetchNotifications, 25000); // 25s polling

    bell.addEventListener("click", (e) => {
      e.stopPropagation();
      panel.classList.toggle("open");
    });

    panel.addEventListener("click", (e) => e.stopPropagation());

    const markReadBtn = panel.querySelector(".uniguard-notif-markread");
    markReadBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      const allIds = NOTIFS.map(n => String(n.id));
      setStoredReadIds(allIds);
      render();
    });

    document.addEventListener("click", () => panel.classList.remove("open"));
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

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();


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

(function() { if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", updateGreeting); } else { updateGreeting(); } })();
