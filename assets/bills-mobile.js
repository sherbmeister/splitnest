(() => {
  const appInfo = window.Capacitor?.Plugins?.BillsAppInfo;
  const biometrics = window.Capacitor?.Plugins?.BillsBiometrics;
  const nativeNotifications = window.Capacitor?.Plugins?.SplitNestNotifications;
  const isMobileApp = Boolean(appInfo || window.Capacitor?.getPlatform?.() === "android");
  const userId = document.body?.dataset?.userId || "";
  const csrf = document.querySelector('meta[name="splitnest-csrf"]')?.getAttribute("content") || "";
  let hiddenAt = 0;

  const notifyKey = "splitnestNotifiedExpenseNotifications";
  const notifiedIds = (() => {
    try {
      return new Set(JSON.parse(sessionStorage.getItem(notifyKey) || "[]").map(String));
    } catch (error) {
      return new Set();
    }
  })();

  const saveNotifiedIds = () => {
    try {
      sessionStorage.setItem(notifyKey, JSON.stringify(Array.from(notifiedIds).slice(-60)));
    } catch (error) {
      // Notification de-duping still works for the current page even without storage.
    }
  };

  const openAppstore = async () => {
    try {
      if (appInfo?.openAppstore) {
        await appInfo.openAppstore();
        return;
      }
    } catch (error) {
      // Browser fallback below.
    }
    window.location.href = "https://appstore.quantumnet.space/";
  };

  const showMobileLock = () => {
    let shell = document.querySelector("[data-splitnest-mobile-lock]");
    if (shell) return shell;
    shell = document.createElement("div");
    shell.className = "splitnest-mobile-lock";
    shell.setAttribute("data-splitnest-mobile-lock", "1");
    shell.innerHTML = '<div class="splitnest-mobile-lock-card"><img src="/assets/icons/splitnest-icon-192.png?v=2" alt=""><h2>Unlock SplitNest</h2><p>Use fingerprint or device unlock to continue.</p><button type="button">Unlock</button><span></span></div>';
    document.body.appendChild(shell);
    return shell;
  };

  const unlockMobileApp = async (force = false) => {
    if (!isMobileApp || !userId || !biometrics?.authenticate) return true;
    if (!force && sessionStorage.getItem("splitnestMobileUnlocked") === "1") return true;
    const shell = showMobileLock();
    const status = shell.querySelector("span");
    const button = shell.querySelector("button");
    const attempt = async () => {
      if (status) status.textContent = "";
      try {
        const available = biometrics.isAvailable ? await biometrics.isAvailable() : { available: true };
        if (!available.available) {
          shell.remove();
          sessionStorage.setItem("splitnestMobileUnlocked", "1");
          return true;
        }
        await biometrics.authenticate({
          title: "Unlock SplitNest",
          subtitle: "Use fingerprint or device unlock to open SplitNest."
        });
        shell.remove();
        sessionStorage.setItem("splitnestMobileUnlocked", "1");
        return true;
      } catch (error) {
        if (status) status.textContent = "Unlock cancelled. Try again to open SplitNest.";
        return false;
      }
    };
    button?.addEventListener("click", attempt);
    return attempt();
  };

  const showUpdatePrompt = (installed, available) => {
    const key = `billsUpdatePrompt:${available.versionCode}`;
    try {
      if (sessionStorage.getItem(key)) return false;
      sessionStorage.setItem(key, "1");
    } catch (error) {
      // Storage is just used to avoid repeating the prompt.
    }

    const shell = document.createElement("div");
    shell.className = "bills-update-popup";
    shell.innerHTML = '<div class="bills-update-card" role="alertdialog" aria-live="polite"><h2>SplitNest update available</h2><p></p><div class="bills-update-actions"><button type="button" data-bills-update-now>Open Appstore</button><button type="button" data-bills-update-later>Later</button></div></div>';
    const detail = shell.querySelector("p");
    if (detail) detail.textContent = `Installed ${installed.versionName || installed.versionCode}. Available ${available.versionName}.`;
    shell.querySelector("[data-bills-update-later]")?.addEventListener("click", () => shell.remove());
    shell.querySelector("[data-bills-update-now]")?.addEventListener("click", openAppstore);
    document.body.appendChild(shell);
    window.setTimeout(() => shell.classList.add("show"), 30);
    return true;
  };

  const checkForUpdate = async () => {
    if (!isMobileApp) return;
    try {
      const response = await fetch("https://appstore.quantumnet.space/api/apps.json?t=" + Date.now(), { cache: "no-store" });
      if (!response.ok) return;
      const catalogue = await response.json();
      const installed = appInfo?.getInfo
        ? await appInfo.getInfo()
        : { packageName: "com.myname.bills", versionName: "older app", versionCode: 0 };
      const app = (catalogue.apps || []).find((item) => item.package_name === installed.packageName);
      if (!app || Number(app.version_code) <= Number(installed.versionCode || 0)) return;
      const shown = showUpdatePrompt(installed, { versionName: app.version, versionCode: app.version_code });
      if (shown && nativeNotifications?.notify) {
        try {
          await nativeNotifications.notify({
            id: 99000 + (Number(app.version_code) % 1000),
            title: "SplitNest update available",
            body: `Version ${app.version} is ready in Quantum Appstore.`
          });
        } catch (error) {
          // The popup is already visible, so native notification failure is non-blocking.
        }
      }
    } catch (error) {
      // Update checks should never block the bills workspace.
    }
  };

  const showToast = (notification) => {
    const shell = document.createElement("a");
    shell.className = "splitnest-notification-toast";
    shell.href = notification.url || "index.php";
    shell.innerHTML = "<strong></strong><span></span>";
    shell.querySelector("strong").textContent = notification.title || "New SplitNest update";
    shell.querySelector("span").textContent = notification.body || "There is a new house expense.";
    document.body.appendChild(shell);
    requestAnimationFrame(() => shell.classList.add("show"));
    window.setTimeout(() => shell.classList.remove("show"), 8000);
    window.setTimeout(() => shell.remove(), 8600);
  };

  const requestNotificationPermission = async () => {
    if (!document.body?.dataset?.notifyApp || document.body.dataset.notifyApp !== "1") return;
    if (nativeNotifications?.requestPermission) {
      try {
        await nativeNotifications.requestPermission();
      } catch (error) {
        // Android may already have a decision recorded; the toast fallback still works.
      }
      return;
    }
    if ("Notification" in window && Notification.permission === "default") {
      try {
        await Notification.requestPermission();
      } catch (error) {
        // Browser notification permission is optional.
      }
    }
  };

  const fireNotification = async (notification) => {
    if (document.body?.dataset?.notifyApp !== "1") {
      showToast(notification);
      return;
    }
    if (nativeNotifications?.notify) {
      try {
        const nativeId = Number.parseInt(notification.native_id || notification.id, 10);
        await nativeNotifications.notify({
          id: Number.isFinite(nativeId) ? nativeId : Math.floor(Date.now() % 100000),
          title: notification.title || "New house expense",
          body: notification.body || "A new expense was added in SplitNest.",
          url: notification.url || "index.php"
        });
        showToast(notification);
        return;
      } catch (error) {
        // Fall through to web notification/toast.
      }
    }
    if ("Notification" in window && Notification.permission === "granted") {
      try {
        const popup = new Notification(notification.title || "New house expense", {
          body: notification.body || "A new expense was added in SplitNest.",
          icon: "/assets/icons/splitnest-icon-192.png?v=2",
          tag: `splitnest-expense-${notification.id || Date.now()}`
        });
        popup.onclick = () => {
          window.focus();
          window.location.href = notification.url || "index.php";
        };
        showToast(notification);
        return;
      } catch (error) {
        // Fall through to toast.
      }
    }
    showToast(notification);
  };

  const pollNotifications = async () => {
    if (!userId) return;
    try {
      const response = await fetch("notifications_poll.php?t=" + Date.now(), {
        cache: "no-store",
        headers: csrf ? { "X-CSRF-Token": csrf } : {}
      });
      if (!response.ok) return;
      const payload = await response.json();
      if (!payload?.ok || !Array.isArray(payload.notifications)) return;
      document.body.dataset.notifyApp = payload.notify_app ? "1" : "0";
      const fresh = payload.notifications
        .filter((notification) => !notifiedIds.has(String(notification.id)))
        .reverse();
      for (const notification of fresh) {
        notifiedIds.add(String(notification.id));
        await fireNotification(notification);
      }
      if (fresh.length) saveNotifiedIds();
    } catch (error) {
      // Polling should stay invisible when the network is unavailable.
    }
  };

  if (userId) {
    unlockMobileApp().finally(() => {
      requestNotificationPermission();
      pollNotifications();
      window.setInterval(pollNotifications, 60000);
    });
    document.addEventListener("visibilitychange", () => {
      if (!isMobileApp || !userId) return;
      if (document.visibilityState === "hidden") {
        hiddenAt = Date.now();
        return;
      }
      if (hiddenAt && Date.now() - hiddenAt > 120000) {
        sessionStorage.removeItem("splitnestMobileUnlocked");
        unlockMobileApp(true);
      }
    });
  }
  checkForUpdate();
})();
