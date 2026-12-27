(() => {
  const root = "../backend";
  let csrf = "";
  const $ = (selector, scope = document) => scope.querySelector(selector);
  const escapeHtml = (value) =>
    String(value ?? "").replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    );
  const money = (value) =>
    new Intl.NumberFormat("en-PH", {
      style: "currency",
      currency: "PHP",
      maximumFractionDigits: 2,
    }).format(Number(value || 0));
  const date = (value) =>
    value
      ? new Date(
          String(value).includes("T") || String(value).includes(" ")
            ? value
            : `${value}T00:00:00`,
        ).toLocaleDateString()
      : "—";
  async function api(path, options = {}) {
    const headers = {
      Accept: "application/json",
      ...(options.body
        ? { "Content-Type": "application/json", "X-CSRF-Token": csrf }
        : {}),
      ...options.headers,
    };
    const response = await fetch(`${root}/${path}`, {
      ...options,
      headers,
      credentials: "same-origin",
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(body.error || "Request failed.");
    if (body.csrf_token) csrf = body.csrf_token;
    return body;
  }
  const showMessage = (el, message) => {
    if (el) el.textContent = message;
  };
  function enablePasswordToggles() {
    document.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
      const passwordInput = document.getElementById(
        toggle.getAttribute("aria-controls"),
      );
      if (!passwordInput) return;

      toggle.addEventListener("click", () => {
        const shouldShow = passwordInput.type === "password";
        passwordInput.type = shouldShow ? "text" : "password";
        toggle.classList.toggle("is-password-visible", shouldShow);
        toggle.setAttribute("aria-pressed", String(shouldShow));
        toggle.setAttribute(
          "aria-label",
          `${shouldShow ? "Hide" : "Show"} password`,
        );
        passwordInput.focus({ preventScroll: true });
      });
    });
  }
  const packageScrollKey = "nardeth-admin-packages-scroll";
  function reloadKeepingPackageScroll(
    toastMessage = "",
    scrollY = window.scrollY,
  ) {
    sessionStorage.setItem(
      packageScrollKey,
      JSON.stringify({
        path: location.pathname,
        y: scrollY,
        toast: toastMessage,
      }),
    );
    location.reload();
  }
  function restorePackageScroll() {
    const saved = sessionStorage.getItem(packageScrollKey);
    if (!saved) return;
    sessionStorage.removeItem(packageScrollKey);
    try {
      const position = JSON.parse(saved);
      if (position.path === location.pathname) {
        if (typeof position.toast === "string" && position.toast)
          showAdminToast(position.toast);
        if (Number.isFinite(position.y)) {
          requestAnimationFrame(() =>
            requestAnimationFrame(() => {
              window.scrollTo(0, position.y);
              document.documentElement.classList.remove(
                "admin-package-restoring",
              );
            }),
          );
        }
      }
    } catch (_) {}
  }
  const post = (path, data) =>
    api(path, {
      method: "POST",
      body: JSON.stringify({ ...data, _csrf_token: csrf }),
    });
  function confirmAdminAction({ title, message, confirmLabel = "Confirm", danger = false }) {
    const dialog = document.createElement("dialog");
    dialog.className = "admin-confirm-dialog";
    const content = document.createElement("div");
    content.className = "admin-confirm-dialog__content";
    const heading = document.createElement("h2");
    heading.textContent = title;
    const description = document.createElement("p");
    description.textContent = message;
    const actions = document.createElement("div");
    actions.className = "admin-confirm-dialog__actions";
    const cancelButton = document.createElement("button");
    cancelButton.type = "button";
    cancelButton.className = "btn btn-outline-secondary";
    cancelButton.textContent = "Cancel";
    const confirmButton = document.createElement("button");
    confirmButton.type = "button";
    confirmButton.className = danger
      ? "admin-confirm-dialog__confirm admin-confirm-dialog__confirm--danger"
      : "admin-confirm-dialog__confirm";
    confirmButton.textContent = confirmLabel;
    actions.append(cancelButton, confirmButton);
    content.append(heading, description, actions);
    dialog.append(content);
    document.body.append(dialog);

    return new Promise((resolve) => {
      dialog.addEventListener("close", () => {
        const confirmed = dialog.returnValue === "confirm";
        dialog.remove();
        resolve(confirmed);
      }, { once: true });
      cancelButton.addEventListener("click", () => dialog.close("cancel"));
      confirmButton.addEventListener("click", () => dialog.close("confirm"));
      dialog.showModal();
    });
  }
  function showAdminToast(message, type = "success", container = document.body) {
    document.querySelector(".admin-action-toast")?.remove();
    const toast = document.createElement("div");
    toast.className = `admin-action-toast admin-action-toast--${type}`;
    if (container !== document.body) toast.classList.add("admin-action-toast--dialog");
    toast.setAttribute("role", type === "error" ? "alert" : "status");
    toast.setAttribute("aria-live", type === "error" ? "assertive" : "polite");
    const icon = document.createElement("span");
    icon.className = "admin-action-toast__icon";
    icon.setAttribute("aria-hidden", "true");
    icon.textContent = type === "error" ? "!" : "✓";
    const text = document.createElement("span");
    text.className = "admin-action-toast__message";
    text.textContent = message;
    toast.append(icon, text);
    if (container === document.body) document.body.append(toast);
    else container.prepend(toast);
    window.setTimeout(() => {
      toast.classList.add("is-leaving");
      window.setTimeout(() => toast.remove(), 220);
    }, 3000);
  }
  window.showAdminToast = showAdminToast;
  async function customerTools() {
    const nav = $(".site-navigation");
    if (
      !nav ||
      document.body.classList.contains("admin") ||
      document.body.classList.contains("auth-page") ||
      document.body.classList.contains("reservation-page")
    )
      return;
    const slot = document.createElement("span");
    slot.className = "customer-tools";
    slot.innerHTML =
      '<span class="account-menu-wrap"><button class="account-menu-button" type="button" aria-haspopup="true" aria-expanded="false"><span class="account-menu-button__label">My Profile</span><span class="account-menu-chevron" aria-hidden="true"></span></button><span class="account-menu" hidden><a class="account-profile-link" href="Customer-profile.html">My Profile</a><a href="Customer-set-appointment.html">Set Appointment</a><a href="Customer-appointments.html">My Appointments</a><a href="Customer-bookings.html">My bookings</a><a href="Customer-payments.html">Payments</a><a href="Customer-notifications.html">Notifications <span class="unread-count" hidden>0</span></a><a href="log-in.html" data-logout>Logout</a></span></span>';
    nav.append(slot);
    let user;
    try {
      ({ user } = await api("auth/session.php"));
    } catch (error) {
      slot.remove();
      console.error("Unable to load the customer session.", error);
      return;
    }
    if (user?.role !== "customer") {
      slot.remove();
      return;
    }

    nav.querySelector(".sign-in-link")?.remove();
    const accountWrap = slot.querySelector(".account-menu-wrap"),
      accountButton = slot.querySelector(".account-menu-button"),
      accountMenu = slot.querySelector(".account-menu");
    accountButton.addEventListener("click", () => {
      accountMenu.hidden = !accountMenu.hidden;
      accountButton.setAttribute(
        "aria-expanded",
        String(!accountMenu.hidden),
      );
    });
    document.addEventListener("click", (event) => {
      if (
        window.innerWidth > 991 &&
        !accountWrap.contains(event.target)
      ) {
        accountMenu.hidden = true;
        accountButton.setAttribute("aria-expanded", "false");
      }
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        accountMenu.hidden = true;
        accountButton.setAttribute("aria-expanded", "false");
      }
    });

    const badge = slot.querySelector(".unread-count");
    api("notifications/read.php")
      .then((data) => {
        if (!slot.isConnected) return;
        badge.textContent = data.unread_count;
        badge.hidden = !data.unread_count;
      })
      .catch((error) => {
        console.error("Unable to load the customer notification count.", error);
      });
  }
  async function profilePage() {
    const form = $("#profile-form");
    if (!form) return;
    const roles = location.pathname.toLowerCase().includes("admin-profile")
      ? ["admin"]
      : ["customer"];
    const user = await session(roles);
    if (!user) return;
    const isAdmin = roles[0] === "admin";
    const msg = $("#profile-message"),
      setMessage = (text, error = false) => {
        showMessage(msg, text);
        msg?.classList.toggle("error", error);
      };
    const { profile: p } = await api("profile/read.php");
    let savedProfile = p;
    const populateProfile = (value) => {
      for (const [key, item] of Object.entries({
        full_name: value.name,
        email: value.email,
        username: value.username || "",
        phone: value.phone || "",
        address: value.address || "",
        position: value.position || "",
      }))
        if (form.elements[key]) form.elements[key].value = item;
    };
    populateProfile(savedProfile);
    const info = $("#account-info");
    if (info) {
      const entries = [
        ["Username", p.username || "—"],
        ["Account created", date(p.created_at)],
      ];
      if (roles[0] === "admin")
        entries.push(
          [
            "Last login",
            p.last_login
              ? new Date(p.last_login.replace(" ", "T")).toLocaleString()
              : "—",
          ],
          ["Account role", "Administrator"],
          ["Position", p.position || "—"],
        );
      else entries.push(["Account type", "Customer"]);
      info.innerHTML = entries
        .map(
          ([k, v]) =>
            `<div><dt>${escapeHtml(k)}</dt><dd>${escapeHtml(v)}</dd></div>`,
        )
        .join("");
    }
    const summary = $("#booking-summary");
    if (summary)
      summary.innerHTML = Object.entries({
        Total: p.booking_summary.total,
        Pending: p.booking_summary.pending,
        Approved: p.booking_summary.approved,
        Declined: p.booking_summary.declined,
        Completed: p.booking_summary.completed,
      })
        .map(
          ([k, v]) =>
            `<div class="summary-item"><strong>${v}</strong><span>${k} bookings</span></div>`,
        )
        .join("");
    form.addEventListener("reset", () =>
      setTimeout(() => {
        populateProfile(savedProfile);
        setMessage("Changes cancelled.");
      }, 0),
    );
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (isAdmin) {
        const confirmed = await confirmAdminAction({
          title: "Save profile changes?",
          message: "Save the changes to your administrator profile?",
          confirmLabel: "Save changes",
        });
        if (!confirmed) return;
      }
      try {
        const headers = { "X-CSRF-Token": csrf, Accept: "application/json" };
        const response = await fetch(`${root}/profile/update.php`, {
          method: "POST",
          body: new FormData(form),
          headers,
          credentials: "same-origin",
        });
        const result = await response.json();
        if (!response.ok)
          throw new Error(result.error || "Profile could not be saved.");
        const fresh = (await api("profile/read.php")).profile;
        savedProfile = fresh;
        populateProfile(savedProfile);
        if (isAdmin) showAdminToast(result.message || "Profile changes saved.");
        else setMessage(result.message);
      } catch (error) {
        if (isAdmin) showAdminToast(error.message, "error");
        else setMessage(error.message, true);
      }
    });
    const password = $("#password-form");
    password?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const confirmed = await confirmAdminAction({
        title: "Change password?",
        message: "Save this new password for your account?",
        confirmLabel: "Change password",
      });
      if (!confirmed) return;
      try {
        await post(
          "profile/password.php",
          Object.fromEntries(new FormData(password).entries()),
        );
        password.reset();
        showAdminToast("Password changed.");
      } catch (error) {
        showAdminToast(error.message, "error");
      }
    });
  }
  async function customerBookingsPage() {
    const box = $("#customer-bookings");
    if (!box) return;
    const user = await session(["customer"]);
    if (!user) return;
    try {
      const { bookings } = await api("bookings/read.php");
      box.innerHTML = bookings.length
        ? bookings
            .map(
              (b) => {
                const serviceGroups = Array.isArray(b.service_groups)
                  ? b.service_groups
                  : [];
                const servicesHtml = serviceGroups.length
                  ? serviceGroups
                      .map(
                        (group) => `
                          <section class="booking-services__group">
                            <h4>${escapeHtml(group.category)}</h4>
                            <ul>
                              ${(Array.isArray(group.items) ? group.items : [])
                                .map((service) => {
                                  const quantity =
                                    Number(service.quantity) > 1
                                      ? ` ×${Number(service.quantity)}`
                                      : "";
                                  const inclusionDetails =
                                    service.inclusion_details
                                      ? ` — ${service.inclusion_details}`
                                      : "";
                                  const included = Number(
                                    service.is_package_inclusion,
                                  ) === 1;
                                  return `<li><span>${escapeHtml(`${service.name}${quantity}${inclusionDetails}`)}</span><small class="booking-services__tag${included ? " booking-services__tag--included" : ""}">${included ? "Included" : "Selected"}</small></li>`;
                                })
                                .join("")}
                            </ul>
                          </section>`,
                      )
                      .join("")
                  : '<p class="booking-services__empty">No services are listed for this booking.</p>';
                return `<article class="booking-card" id="booking-${b.booking_id}"><div class="booking-card__top"><div><h2>${escapeHtml(b.event_name)}</h2><p>${escapeHtml(eventTypeLabel(b.event_type, b.other_event_type))} · Booking #${b.booking_id}</p></div><span class="status-badge status-${escapeHtml(b.status)}">${escapeHtml(b.status)}</span></div><div class="booking-meta"><div>Event date<strong>${date(b.event_date)}</strong></div><div>Package<strong>${escapeHtml(b.package_name || "Package unavailable")}</strong></div><div>Total amount<strong>${money(b.total_amount)}</strong></div><div>Submitted<strong>${date(b.created_at)}</strong></div><div>Payment due date<strong>${b.payment_due_date ? date(b.payment_due_date) : "Not set"}</strong></div></div><section class="booking-services"><h3>Selected services by category</h3><div class="booking-services__groups">${servicesHtml}</div></section>${b.decline_reason ? `<p class="decline-reason"><strong>Decline reason:</strong> ${escapeHtml(b.decline_reason)}</p>` : ""}</article>`;
              },
            )
            .join("")
        : '<article class="booking-card">No bookings have been submitted yet.</article>';
    } catch (error) {
      box.textContent = error.message;
    }
  }
  async function customerPaymentsPage() {
    const box = $("#customer-payments");
    if (!box) return;
    if (!(await session(["customer"]))) return;
    try {
      const { payments } = await api("payments/read.php");
      box.innerHTML = payments.length
        ? payments
            .map(
              (p) =>
                `<article class="booking-card"><div class="booking-card__top"><div><h2>Payment #${p.payment_id}</h2><p>Booking #${p.booking_id} · ${escapeHtml(p.package_name || "Package")}</p></div><span class="status-badge status-${escapeHtml(p.payment_status)}">${escapeHtml(p.payment_status)}</span></div><div class="booking-meta"><div>Amount<strong>${money(p.amount)}</strong></div><div>Date<strong>${date(p.payment_date)}</strong></div><div>Method<strong>${escapeHtml(p.payment_method)}</strong></div><div>Booking total<strong>${money(p.total_amount)}</strong></div><div>Balance<strong>${money(p.remaining_balance)}</strong></div><div>Reference / note<strong>${escapeHtml(p.reference_note || "—")}</strong></div></div></article>`,
            )
            .join("")
        : '<article class="booking-card">No payment records yet.</article>';
    } catch (error) {
      box.textContent = error.message;
    }
  }
  async function customerCatalog() {
    if (document.body.classList.contains("admin")) return;
    try {
      const { packages } = await api("packages/read.php");
      const grid = $(".package-grid");
      if (grid) {
        const cards = [...grid.querySelectorAll(".package-card")],
          detailPages = {
            "Basic Package": "basic-package.html",
            "Standard Package": "standard-package.html",
            "Premium Package": "premium-package.html",
          };
        packages.forEach((p, i) => {
          let card = cards[i];
          if (!card) {
            card = document.createElement("article");
            card.className = "package-card";
            card.innerHTML =
              '<p class="package-card__label"></p><h3></h3><p class="package-card__price"></p><ul class="detail-list"></ul><a class="text-link" href="basic-package.html">View package details</a>';
            grid.append(card);
          }
          const title = $("h3", card) || card.querySelector("h2");
          if (title) title.textContent = p.name;
          const price = $(".package-card__price", card);
          if (price) price.textContent = money(p.price);
          const list = $(".detail-list", card);
          if (list) {
            const names = (p.services_csv || "")
              .split("||")
              .filter(Boolean)
              .slice(0, 5);
            list.innerHTML = names.length
              ? names.map((s) => `<li>${escapeHtml(s)}</li>`).join("")
              : "<li>No offers are currently included.</li>";
          }
          const detailsLink = card.querySelector('a[href$="package.html"]');
          if (detailsLink && detailPages[p.name]) {
            detailsLink.href = detailPages[p.name];
            detailsLink.textContent = "View package details";
          }
        });
        cards.slice(packages.length).forEach((c) => c.remove());
      }
      const page = location.pathname.split("/").pop().toLowerCase(),
        map = {
          "basic-package.html": "Basic Package",
          "standard-package.html": "Standard Package",
          "premium-package.html": "Premium Package",
        };
      if (map[page]) {
        const p = packages.find(
          (x) => x.name.toLowerCase() === map[page].toLowerCase(),
        );
        if (p) {
          const main = $("main"),
            shell = $(".page-shell", main),
            pricePanel = $(".price-panel", shell);
          document
            .querySelectorAll(".price-panel strong")
            .forEach((el) => (el.textContent = money(p.price)));
          document
            .querySelectorAll(".price-panel .eyebrow")
            .forEach((el) => (el.textContent = p.name));
          const hero = $(".page-hero", main);
          if (hero) {
            const heading = $("h1", hero),
              description = hero.querySelector("p:not(.eyebrow)");
            if (heading) heading.textContent = p.name;
            if (description && p.description)
              description.textContent = p.description;
          }
          if (shell) {
            [...shell.children].forEach((child) => {
              if (
                !child.matches(
                  ".image-strip,.price-panel,#current-package-inclusions",
                )
              )
                child.hidden = true;
            });
            const section = $("#current-package-inclusions");
            if (section) {
              const groups = Object.entries(p.service_groups || {});
              const categoryImages = {
                Catering: {
                  src: "package-catering.jpg",
                  alt: "Filipino dishes arranged for a wedding feast",
                },
                "Attire & Beauty": {
                  src: "package-attire-beauty.jpg",
                  alt: "Bride in a wedding gown with her bridesmaids",
                },
                "Photography & Video": {
                  src: "package-photography-video.jpg",
                  alt: "Photographer capturing the newlywed couple",
                },
                "Decor & Flowers": {
                  src: "package-decor-flowers.jpg",
                  alt: "Outdoor wedding ceremony decorated with flowers",
                },
                Coordination: {
                  src: "package-coordination.jpg",
                  alt: "Event organizer arranging flowers at a wedding reception",
                },
                "Cake & Sweets": {
                  src: "package-cake-sweets.jpg",
                  alt: "Multi-tier wedding cake and an elegant dessert table",
                },
                "Invitations & Souvenirs": {
                  src: "package-invitations-souvenirs.jpg",
                  alt: "Wedding invitation with floral details and jewelry",
                },
                Other: {
                  src: "package-other.jpg",
                  alt: "Elegant wedding reception table setting",
                },
              };
              section.innerHTML = `<h2>Package inclusions</h2><div class="package-inclusion-groups">${groups.length ? groups
                .map(([category, items]) => {
                  const image = categoryImages[category] || categoryImages.Other;
                  return `<section class="package-inclusion-group"><img class="package-inclusion-group__image" src="../Assets/imagess/${image.src}" alt="${escapeHtml(image.alt)}" loading="lazy" decoding="async"><h3>${escapeHtml(category)}</h3><ul class="detail-list">${items.map((item) => `<li>${escapeHtml(item.label)}</li>`).join("")}</ul></section>`;
                })
                .join("") : "<p>No offers are currently included.</p>"}</div>`;
            }
            if (section && pricePanel) shell.insertBefore(section, pricePanel);
          }
        }
      }
    } catch (error) {
      const section = $("#current-package-inclusions");
      if (section) {
        section.innerHTML = "<h2>Package inclusions</h2><p></p>";
        section.querySelector("p").textContent =
          error.message || "Offers are temporarily unavailable.";
      }
    }
  }
  async function notificationsPage() {
    const box = $("#notifications-list");
    if (!box) return;
    const expected = document.body.classList.contains("admin")
      ? ["admin"]
      : ["customer"];
    const user = await session(expected);
    if (!user) return;
    const render = async () => {
      const data = await api("notifications/read.php");
      box.innerHTML = data.notifications.length
        ? data.notifications
            .map((n) => {
              const viewButton = n.booking_id
                ? `<button class="button button--light" data-open-notification="${n.notification_id}" data-booking="${n.booking_id}" type="button">View booking</button>`
                : n.appointment_id
                  ? `<button class="button button--light" data-open-notification="${n.notification_id}" data-appointment="${n.appointment_id}" type="button">View appointment</button>`
                  : "";
              return `<article class="notification-card ${Number(n.is_read) ? "" : "unread"}"><div><h2>${escapeHtml(n.title)}${Number(n.is_sample) ? ' <small class="sample-record-label">SAMPLE</small>' : ""}</h2><p>${escapeHtml(n.message)}</p><time>${new Date(String(n.created_at).replace(" ", "T")).toLocaleString()}</time></div><div class="notification-card__actions">${viewButton}<button class="button button--light notification-delete-button" data-delete-notification="${n.notification_id}" aria-label="Delete notification: ${escapeHtml(n.title)}" type="button">Delete</button></div></article>`;
            })
            .join("")
        : '<article class="notification-card">You have no notifications yet.</article>';
      document.querySelectorAll("[data-open-notification]").forEach((button) =>
        button.addEventListener("click", async () => {
          try {
            await post("notifications/update.php", {
              notification_id: Number(button.dataset.openNotification),
            });
            location.href = button.dataset.appointment
              ? user.role === "admin"
                ? `Admin-appointments.html#appointment-${button.dataset.appointment}`
                : `Customer-appointments.html#appointment-${button.dataset.appointment}`
              : user.role === "admin"
                ? "Admin-bookings.html"
                : `Customer-bookings.html#booking-${button.dataset.booking}`;
          } catch (error) {
            box.prepend(document.createTextNode(error.message));
          }
        }),
      );
      document.querySelectorAll("[data-delete-notification]").forEach((button) =>
        button.addEventListener("click", async () => {
          const confirmed = await confirmAdminAction({
            title: "Delete notification?",
            message:
              "This notification will be permanently deleted. This action cannot be undone.",
            confirmLabel: "Delete",
            danger: true,
          });
          if (!confirmed) return;
          try {
            await post("notifications/delete.php", {
              notification_id: Number(button.dataset.deleteNotification),
            });
            try {
              await render();
            } catch (error) {
              showAdminToast(
                `Notification deleted, but the list could not refresh. Reload the page. ${error.message}`,
                "error",
              );
              return;
            }
            showAdminToast("Notification deleted.");
          } catch (error) {
            showAdminToast(error.message, "error");
          }
        }),
      );
    };
    await render();
    $("#mark-all-read")?.addEventListener("click", async () => {
      try {
        await post("notifications/update.php", { all: true });
        await render();
      } catch (error) {
        box.prepend(document.createTextNode(error.message));
      }
    });
  }

  async function customerAppointmentsPage() {
    const form = $("#appointment-form"),
      box = $("#customer-appointments");
    if (!form && !box) return;
    if (!(await session(["customer"]))) return;
    if (form) {
      try {
        const { profile } = await api("profile/read.php");
        form.elements.full_name.value = profile.name || "";
        form.elements.email.value = profile.email || "";
        form.elements.contact_number.value = profile.phone || "";
        const purposeSelect = form.elements.appointment_purpose;
        const customPurposeInput = form.elements.appointment_purpose_custom;
        const syncCustomPurposeInput = () => {
          const isCustomPurpose = purposeSelect.value === "other";
          customPurposeInput.hidden = !isCustomPurpose;
          customPurposeInput.required = isCustomPurpose;
          if (!isCustomPurpose) customPurposeInput.value = "";
        };
        purposeSelect.addEventListener("change", syncCustomPurposeInput);
        syncCustomPurposeInput();
        const today = new Date();
        form.elements.appointment_date.min = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;
        form.addEventListener("reset", () =>
          setTimeout(() => {
            form.elements.full_name.value = profile.name || "";
            form.elements.email.value = profile.email || "";
            syncCustomPurposeInput();
          }, 0),
        );
        form.addEventListener("submit", async (e) => {
          e.preventDefault();
          const msg = $("#appointment-form-message"),
            submit = form.querySelector('[type="submit"]');
          submit.disabled = true;
          try {
            const appointmentDate = date(form.elements.appointment_date.value);
            const appointmentTime = new Date(
              `1970-01-01T${form.elements.appointment_time.value}:00`,
            ).toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
            const appointmentPurpose =
              purposeSelect.value === "other"
                ? customPurposeInput.value.trim()
                : purposeSelect.selectedOptions[0].textContent.trim();
            const confirmed = await confirmAdminAction({
              title: "Confirm appointment request",
              message: `Submit your ${appointmentPurpose} appointment for ${appointmentDate} at ${appointmentTime}?`,
              confirmLabel: "Submit request",
            });
            if (!confirmed) return;

            msg.classList.remove("error");
            msg.textContent = "";
            const result = await post(
              "appointments/create.php",
              Object.fromEntries(new FormData(form).entries()),
            );
            const successMessage = `Request ${result.reference_number} submitted and is pending review. Track it in My Appointments.`;
            msg.textContent = successMessage;
            showAdminToast(successMessage);
            form.reset();
          } catch (error) {
            msg.textContent = error.message;
            msg.classList.add("error");
            showAdminToast(error.message, "error");
          } finally {
            submit.disabled = false;
          }
        });
      } catch (error) {
        $("#appointment-form-message").textContent = error.message;
      }
    }
    if (box) {
      try {
        const { appointments } = await api("appointments/read.php");
        box.innerHTML = appointments.length
          ? appointments
              .map(
                (a) =>
                  `<article class="booking-card appointment-card" id="appointment-${a.appointment_id}"><div class="booking-card__top"><div><h2>${escapeHtml(a.reference_number)}</h2><p>${escapeHtml(appointmentPurposeLabel(a.appointment_purpose, a.appointment_purpose_custom))}</p></div><span class="status-badge status-${escapeHtml(a.status)}">${escapeHtml(a.status)}</span></div><div class="booking-meta"><div>Appointment date<strong>${date(a.appointment_date)}</strong></div><div>Time<strong>${String(a.appointment_time).slice(0, 5)}</strong></div><div>Consultation method<strong>${escapeHtml(a.appointment_type.replaceAll("_", " "))}</strong></div><div>Submitted<strong>${date(a.created_at)}</strong></div></div><p>${escapeHtml(a.customer_message || "No additional message.")}</p>${a.admin_message ? `<p class="decline-reason"><strong>Administrator remarks:</strong> ${escapeHtml(a.admin_message)}</p>` : ""}${a.status === "pending" ? `<div class="actions"><button class="button button--light" data-cancel-appointment="${a.appointment_id}">Cancel appointment</button></div>` : ""}</article>`,
              )
              .join("")
          : '<article class="booking-card">No appointment requests yet. <a href="Customer-set-appointment.html">Set an appointment</a>.</article>';
        box.querySelectorAll("[data-cancel-appointment]").forEach((button) =>
          button.addEventListener("click", async () => {
            if (!confirm("Cancel this pending appointment?")) return;
            button.disabled = true;
            try {
              await post("appointments/action.php", {
                appointment_id: Number(button.dataset.cancelAppointment),
                action: "cancel",
              });
              location.reload();
            } catch (error) {
              button.disabled = false;
              alert(error.message);
            }
          }),
        );
      } catch (error) {
        box.textContent = error.message;
      }
    }
  }
  async function adminAppointmentsPage() {
    const box = $("#admin-appointments");
    if (!box || !(await session(["admin"]))) return;
    const render = async () => {
      const { appointments } = await api("appointments/read.php");
      box.innerHTML = appointments.length
        ? appointments
            .map(
              (a) =>
                `<article class="booking-card admin-appointment-card" id="appointment-${a.appointment_id}"><div class="booking-card__top"><div><h2>${escapeHtml(a.reference_number)} · ${escapeHtml(a.customer_name)}${Number(a.is_sample) ? ' <small class="sample-record-label">SAMPLE</small>' : ""}</h2><p>${escapeHtml(a.email)} · ${escapeHtml(a.contact_number || a.customer_phone || "—")}</p></div><span class="status-badge status-${escapeHtml(a.status)}">${escapeHtml(a.status)}</span></div><div class="booking-meta"><div>Customer selected date<strong>${date(a.appointment_date)}</strong></div><div>Customer selected time<strong>${String(a.appointment_time).slice(0, 5)}</strong></div><div>Purpose<strong>${escapeHtml(appointmentPurposeLabel(a.appointment_purpose, a.appointment_purpose_custom))}</strong></div><div>Method<strong>${escapeHtml(a.appointment_type.replaceAll("_", " "))}</strong></div><div>Guests<strong>${a.estimated_guests}</strong></div><div>Submitted<strong>${date(a.created_at)}</strong></div></div><p class="admin-appointment-card__message"><strong>Customer message:</strong><span>${escapeHtml(a.customer_message || "—")}</span></p><label class="admin-remarks">Admin remarks<textarea data-remarks="${a.appointment_id}" maxlength="1000">${escapeHtml(a.admin_message || "")}</textarea></label><div class="actions admin-appointment-card__actions"><button class="button button--light" data-admin-action="remarks" data-id="${a.appointment_id}">Save remarks</button>${a.status === "pending" ? `<button class="button" data-admin-action="approve" data-id="${a.appointment_id}">Approve</button><button class="button button--light" data-admin-action="decline" data-id="${a.appointment_id}">Decline</button>` : ""}${a.status === "approved" ? `<button class="button button--light" data-admin-action="complete" data-id="${a.appointment_id}">Mark completed</button>` : ""}</div></article>`,
            )
            .join("")
        : '<article class="booking-card">No appointment requests yet.</article>';
      box.querySelectorAll("[data-admin-action]").forEach((button) =>
        button.addEventListener("click", async () => {
          const action = button.dataset.adminAction,
            id = Number(button.dataset.id),
            remarks =
              box.querySelector(`[data-remarks="${id}"]`)?.value || "";
          if (
            action === "complete" &&
            !confirm("Mark this appointment as completed?")
          )
            return;
          try {
            if (action === "approve" || action === "decline") {
              const confirmed = await confirmAdminAction({
                title:
                  action === "approve"
                    ? "Approve appointment?"
                    : "Decline appointment?",
                message:
                  action === "approve"
                    ? "Approve this appointment at the date and time selected by the customer?"
                    : "Decline this appointment? The entered remarks will be sent as the reason.",
                confirmLabel: action === "approve" ? "Approve" : "Decline",
                danger: action === "decline",
              });
              if (!confirmed) return;
            }

            button.disabled = true;
            await post("appointments/action.php", {
              appointment_id: id,
              action,
              admin_message: remarks,
            });

            try {
              await render();
            } catch (error) {
              button.disabled = false;
              const actionResult =
                action === "approve"
                  ? "approved"
                  : action === "decline"
                    ? "declined"
                    : "updated";
              showAdminToast(
                `Appointment ${actionResult}, but the list could not refresh. Reload the page. ${error.message}`,
                "error",
              );
              return;
            }

            if (action === "approve") showAdminToast("Appointment approved.");
            if (action === "decline") showAdminToast("Appointment declined.");
          } catch (error) {
            button.disabled = false;
            showAdminToast(error.message, "error");
          }
        }),
      );
    };
    try {
      await render();
      const requestedAppointment = location.hash.match(/^#appointment-(\d+)$/)?.[1];
      if (requestedAppointment) {
        requestAnimationFrame(() => {
          document.getElementById(`appointment-${requestedAppointment}`)?.scrollIntoView({ behavior: "smooth", block: "start" });
        });
      }
    } catch (error) {
      box.textContent = error.message;
    }
  }
  async function authForms() {
    const login = $("#login-form"),
      register = $("#register-form");
    const form = login || register;
    if (!form) return false;
    const authParams = new URLSearchParams(location.search);
    const embeddedBooking =
      authParams.get("next") === "booking" &&
      authParams.get("embedded") === "1";
    if (embeddedBooking) {
      document.body.classList.add("embedded-booking-auth");
    }
    await api("auth/session.php");
    const message = $("#auth-message");
    if (authParams.get("next") === "booking") {
      const switchLink = $(".auth-switch a");
      if (switchLink) {
        const signupParams = new URLSearchParams({ next: "booking" });
        if (embeddedBooking) signupParams.set("embedded", "1");
        switchLink.href = `${switchLink.getAttribute("href").split("?")[0]}?${signupParams}`;
      }
    }
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      showMessage(message, "Please wait…");
      try {
        await api("auth/session.php");
        const data = Object.fromEntries(new FormData(form).entries());
        const result = await post(
          login ? "auth/login.php" : "auth/register.php",
          data,
        );
        const returnToBooking = authParams.get("next") === "booking";
        if (
          embeddedBooking &&
          window.parent !== window &&
          result.role === "customer"
        ) {
          window.parent.postMessage(
            { type: "nardeth:auth-state-changed", role: result.role },
            location.origin,
          );
        }
        if (returnToBooking && result.role !== "admin") {
          location.href = embeddedBooking
            ? "form.html?embedded=1#booking-form"
            : "form.html";
        } else if (window.top !== window.self && result.role !== "admin") {
          location.href = "form.html?embedded=1#booking-form";
        } else {
          location.href = result.redirect;
        }
      } catch (error) {
        showMessage(message, error.message);
      }
    });
    return true;
  }

  async function session(roles = []) {
    const result = await api("auth/session.php");
    const user = result.user;
    if (!user || (roles.length && !roles.includes(user.role))) {
      const returnToBooking =
        location.pathname.split("/").pop().toLowerCase() === "form.html";
      location.href = returnToBooking
        ? `log-in.html?next=booking${window.top !== window.self ? "&embedded=1" : ""}`
        : "log-in.html";
      return null;
    }
    return user;
  }

  function setupBookingPopover() {
    const popover = $("#booking-popover");
    if (!popover) return;
    const frame = $(".booking-popover__frame", popover);
    if (!frame) return;

    const updateView = () => {
      const frameUrl = new URL(frame.contentWindow.location.href);
      const authPage =
        ["log-in.html", "sign-up.html"].includes(
          frameUrl.pathname.split("/").pop().toLowerCase(),
        ) &&
        frameUrl.searchParams.get("next") === "booking" &&
        frameUrl.searchParams.get("embedded") === "1";
      popover.classList.toggle("booking-popover--auth", authPage);
    };
    frame.addEventListener("load", updateView);
    window.addEventListener("message", async (event) => {
      if (
        event.origin !== location.origin ||
        event.source !== frame.contentWindow ||
        event.data?.type !== "nardeth:auth-state-changed" ||
        event.data?.role !== "customer"
      )
        return;
      await customerTools();
    });
    updateView();
  }

  function bookingNavigation() {
    document.addEventListener(
      "click",
      async (event) => {
        const trigger = event.target.closest(
          '[popovertarget="booking-popover"], a[href$="form.html"]',
        );
        if (!trigger) return;
        if (trigger.matches('[popovertargetaction="hide"]')) return;
        event.preventDefault();
        const popover = $("#booking-popover");
        if (popover?.showPopover) popover.showPopover();
      },
      true,
    );
  }

  async function bookingForm() {
    const form = $("#reservation-form");
    if (!form) return;
    const message = $("#booking-message");
    const submitButton = form.querySelector('[type="submit"]');
    try {
      const user = await session(["customer"]);
      if (!user) return;
      const eventType = form.elements.event_type;
      const otherEventType = form.elements.other_event_type;
      const otherEventField = $("#other-event-field");
      const packageMessage = $("#package-message");
      const pkg = form.elements.package_id;
      const serviceOptions = $("#booking-service-options");
      const serviceSearch = $("#booking-service-search");
      const serviceSummary = $("#booking-service-summary");
      const servicesField = $("#services-management-field");
      const weddingServiceChoice = $("#wedding-service-choice-field");
      const packageOfferPreview = $("#package-offer-preview");
      const serviceChoiceInputs = [
        ...form.querySelectorAll('[name="service_selection_mode"]'),
      ];
      let bookingPackages = [];
      let customSelectionPackageId = null;
      const serviceCategoryOrder = [
        "Catering",
        "Attire & Beauty",
        "Photography & Video",
        "Decor & Flowers",
        "Coordination",
        "Cake & Sweets",
        "Invitations & Souvenirs",
        "Other",
      ];
      const selectedServices = () =>
        [
          ...form.querySelectorAll(
            '[name="service_ids"]:checked:not(:disabled)',
          ),
        ];
      const updateServiceSummary = () => {
        const selected = selectedServices();
        if (!serviceSummary) return;
        serviceSummary.textContent = selected.length
          ? `${selected.length} service${selected.length === 1 ? "" : "s"} selected.`
          : "Select at least one service.";
      };
      const renderServiceOptions = (services) => {
        if (!serviceOptions) return;
        const groups = new Map();
        services.forEach((service) => {
          const category = service.category || "Other";
          if (!groups.has(category)) groups.set(category, []);
          groups.get(category).push(service);
        });
        const categoryEntries = [...groups.entries()].sort(([a], [b]) => {
          const positionA = serviceCategoryOrder.indexOf(a);
          const positionB = serviceCategoryOrder.indexOf(b);
          return (positionA < 0 ? serviceCategoryOrder.length : positionA) -
            (positionB < 0 ? serviceCategoryOrder.length : positionB) ||
            a.localeCompare(b);
        });
        serviceOptions.innerHTML = categoryEntries.length
          ? categoryEntries
              .map(
                ([category, items]) =>
                  `<section class="booking-service-category"><h3>${escapeHtml(category)}</h3><div class="booking-service-category__items">${items
                    .map(
                      (service) =>
                        `<label class="booking-service-option"><input type="checkbox" name="service_ids" value="${service.service_id}"><span class="booking-service-option__details"><strong>${escapeHtml(service.name)}</strong>${service.description ? `<small>${escapeHtml(service.description)}</small>` : ""}</span><span class="booking-service-option__price">${money(service.price)}</span></label>`,
                    )
                    .join("")}</div></section>`,
              )
              .join("")
          : "<p>No services are available at the moment. Please contact us for assistance.</p>";
        serviceOptions
          .querySelectorAll('[name="service_ids"]')
          .forEach((checkbox) =>
            checkbox.addEventListener("change", updateServiceSummary),
          );
        updateServiceSummary();
      };
      const setCustomServiceControls = (show) => {
        if (servicesField) servicesField.hidden = !show;
        if (serviceSearch) serviceSearch.disabled = !show;
        serviceOptions
          ?.querySelectorAll('[name="service_ids"]')
          .forEach((checkbox) => {
            checkbox.disabled = !show;
            if (!show) checkbox.checked = false;
          });
        updateServiceSummary();
      };
      const selectPackageServicesByDefault = (packageItem) => {
        const packageId = String(packageItem?.package_id || "");
        if (!packageId || customSelectionPackageId === packageId) return;
        const includedIds = Object.values(packageItem.service_groups || {})
          .flat()
          .map((service) => Number(service.service_id));
        serviceOptions
          ?.querySelectorAll('[name="service_ids"]')
          .forEach((checkbox) => {
            checkbox.checked = includedIds.includes(Number(checkbox.value));
          });
        customSelectionPackageId = packageId;
        updateServiceSummary();
      };
      const renderPackageOfferPreview = (packageItem) => {
        if (!packageOfferPreview) return;
        const includedServices = Object.values(
          packageItem?.service_groups || {},
        ).flat();
        packageOfferPreview.innerHTML = includedServices.length
          ? `<h3>Included in ${escapeHtml(packageItem.name)}</h3><ul>${includedServices.map((service) => `<li>${escapeHtml(service.label)}</li>`).join("")}</ul>`
          : "<p>This package has no active services to accept. Choose your own services instead.</p>";
      };
      serviceSearch?.addEventListener("input", () => {
        const query = serviceSearch.value.trim().toLocaleLowerCase();
        serviceOptions?.querySelectorAll(".booking-service-option").forEach(
          (option) => {
            option.hidden = !option.textContent
              .toLocaleLowerCase()
              .includes(query);
          },
        );
        serviceOptions?.querySelectorAll(".booking-service-category").forEach(
          (category) => {
            category.hidden = !category.querySelector(
              ".booking-service-option:not([hidden])",
            );
          },
        );
      });
      try {
        const { services } = await api("services/read.php");
        renderServiceOptions(services);
      } catch (error) {
        if (serviceOptions)
          serviceOptions.innerHTML =
            "<p>Services could not be loaded. Refresh the page and try again.</p>";
        if (serviceSummary) serviceSummary.textContent = error.message;
      }
      let packageLoadError = "";
      try {
        const { packages } = await api("packages/read.php");
        bookingPackages = packages;
        bookingPackages
          .filter((item) =>
            ["basic", "standard", "premium"].includes(
              String(item.name)
                .toLowerCase()
                .replace(/\s+package$/, "")
                .trim(),
            ),
          )
          .forEach((item) =>
            pkg.add(
              new Option(`${item.name} — ${money(item.price)}`, item.package_id),
            ),
          );
      } catch (error) {
        packageLoadError = error.message;
      }
      const updateConditionalFields = () => {
        const isWedding = eventType.value === "wedding";
        const needsOtherEventType = eventType.value === "others";
        otherEventField.hidden = !needsOtherEventType;
        otherEventType.disabled = !needsOtherEventType;
        otherEventType.required = needsOtherEventType;
        if (!needsOtherEventType) otherEventType.value = "";
        otherEventType.setCustomValidity(
          needsOtherEventType && !otherEventType.value.trim()
            ? "Please specify the event type."
            : "",
        );
        pkg.disabled = !isWedding;
        pkg.required = false;
        if (isWedding) {
          pkg.setCustomValidity("");
          packageMessage.textContent = packageLoadError
            ? "Wedding packages could not be loaded. You can still continue by selecting services."
            : pkg.value
              ? "Choose whether to accept this package offer or select your own services."
              : "Optional: select a wedding package, or choose your own services below.";
          packageMessage.hidden = false;
        } else {
          pkg.value = "";
          pkg.setCustomValidity("");
          packageMessage.textContent =
            "Wedding packages are only available for Wedding Reception.";
          packageMessage.hidden = false;
        }
        const hasSelectedWeddingPackage = isWedding && Boolean(pkg.value);
        const selectedPackage = bookingPackages.find(
          (item) => Number(item.package_id) === Number(pkg.value),
        );
        const offerServices = Object.values(
          selectedPackage?.service_groups || {},
        ).flat();
        const packageOfferInput = serviceChoiceInputs.find(
          (input) => input.value === "package_offer",
        );
        if (weddingServiceChoice)
          weddingServiceChoice.hidden = !hasSelectedWeddingPackage;
        serviceChoiceInputs.forEach((input) => {
          input.disabled = !hasSelectedWeddingPackage;
          input.required = hasSelectedWeddingPackage;
        });
        if (packageOfferInput) {
          packageOfferInput.disabled =
            !hasSelectedWeddingPackage || !offerServices.length;
          if (packageOfferInput.disabled) packageOfferInput.checked = false;
        }
        if (!hasSelectedWeddingPackage) {
          serviceChoiceInputs.forEach((input) => (input.checked = false));
          if (packageOfferPreview) packageOfferPreview.hidden = true;
          setCustomServiceControls(true);
          return;
        }
        const serviceSelection = serviceChoiceInputs.find(
          (input) => input.checked,
        )?.value;
        if (serviceSelection === "package_offer") {
          renderPackageOfferPreview(selectedPackage);
          if (packageOfferPreview) packageOfferPreview.hidden = false;
          setCustomServiceControls(false);
        } else if (serviceSelection === "custom") {
          if (packageOfferPreview) packageOfferPreview.hidden = true;
          setCustomServiceControls(true);
          selectPackageServicesByDefault(selectedPackage);
        } else {
          if (packageOfferPreview) packageOfferPreview.hidden = true;
          setCustomServiceControls(false);
        }
      };
      eventType.addEventListener("change", updateConditionalFields);
      otherEventType.addEventListener("input", updateConditionalFields);
      pkg.addEventListener("change", () => {
        customSelectionPackageId = null;
        updateConditionalFields();
      });
      serviceChoiceInputs.forEach((input) =>
        input.addEventListener("change", () => {
          if (input.value === "package_offer" && input.checked)
            customSelectionPackageId = null;
          updateConditionalFields();
        }),
      );
      form.addEventListener("reset", () =>
        setTimeout(() => {
          updateConditionalFields();
          updateServiceSummary();
        }, 0),
      );
      updateConditionalFields();
      const fullName = form.elements.full_name,
        email = form.elements.email;
      fullName.value = user.name || "";
      fullName.readOnly = true;
      email.value = user.email || "";
      email.readOnly = true;
      form.addEventListener("submit", async (event) => {
        event.preventDefault();
        showMessage(message, "Submitting reservation…");
        if (submitButton) submitButton.disabled = true;
        try {
          const hasSelectedWeddingPackage =
            eventType.value === "wedding" && Boolean(pkg.value);
          const serviceSelection = hasSelectedWeddingPackage
            ? serviceChoiceInputs.find((input) => input.checked)?.value
            : "custom";
          if (hasSelectedWeddingPackage && !serviceSelection) {
            throw new Error(
              "Choose whether to accept the package offer or select your own services.",
            );
          }
          const serviceIds = selectedServices().map((checkbox) =>
            Number(checkbox.value),
          );
          if (serviceSelection === "custom" && !serviceIds.length) {
            throw new Error("Select at least one service for your event.");
          }
          const data = Object.fromEntries(new FormData(form).entries());
          data.guest_count = Number(data.guest_count);
          data.package_id =
            eventType.value === "wedding" && pkg.value ? pkg.value : null;
          data.service_selection_mode = serviceSelection;
          data.service_ids = serviceIds;
          const result = await post("bookings/create.php", data);
          $("#booking-date").textContent = date(data.event_date);
          $("#booking-package").textContent =
            eventType.value === "wedding"
              ? pkg.selectedOptions[0]?.textContent || "—"
              : "No Package Required";
          $("#booking-services").textContent =
            serviceSelection === "package_offer"
              ? "Package offer accepted"
              : `${serviceIds.length} custom service${serviceIds.length === 1 ? "" : "s"} selected`;
          $("#booking-result-status").textContent = result.status;
          $("#booking-result-message").textContent =
            `Request #${result.booking_id} saved. We will review it and get back to you.`;
          showMessage(message, "");
          message?.classList.remove("error");
          $("#booking-confirmation").showModal();
        } catch (error) {
          showMessage(message, error.message);
          message?.classList.add("error");
        } finally {
          if (submitButton) submitButton.disabled = false;
        }
      });
    } catch (error) {
      showMessage(message, error.message);
      message?.classList.add("error");
    }
  }

  function statusBadge(status) {
    const css =
      {
        approved: "badge--confirmed",
        pending: "badge--pending",
        completed: "badge--completed",
        declined: "badge--pending",
        cancelled: "badge--pending",
        paid: "badge--paid",
        partial: "badge--partial",
        unpaid: "badge--pending",
        overdue: "badge--pending",
      }[status] || "badge--pending";
    return `<span class="badge ${css}">${escapeHtml(status)}</span>`;
  }
  function eventTypeLabel(value, otherEventType) {
    if (value === "others" && otherEventType) return otherEventType;
    return (
      {
        birthday: "Birthday",
        debut: "Debut (18th)",
        wedding: "Wedding Reception",
        fiesta: "Fiesta",
        others: "Other",
      }[value] || value
    );
  }
  function appointmentPurposeLabel(value, customPurpose) {
    if (value === "other" && customPurpose) return customPurpose;
    return (
      {
        wedding_consultation: "Wedding Consultation",
        catering_inquiry: "Catering Services Inquiry",
        decoration_consultation: "Event Decoration Consultation",
        package_inquiry: "Package Inquiry",
        event_planning: "Event Planning Consultation",
        other: "Other",
      }[value] || "Other"
    );
  }
  const sampleTag = (record) =>
    Number(record?.is_sample) === 1
      ? '<small class="sample-record-label">SAMPLE</small>'
      : "";
  async function adminPage() {
    const page = location.pathname.split("/").pop().toLowerCase();
    const ids = {
      "admin-dashboard.html": ["dashboard/stats.php"],
      "admin-bookings.html": ["bookings/read.php"],
      "admin-customers.html": ["bookings/read.php"],
      "admin-payments.html": ["payments/read.php"],
      "admin-packages.html": ["packages/read.php"],
    };
    if (!ids[page]) return;
    const user = await session(["admin"]);
    if (!user) return;
    document.querySelectorAll(".admin-user").forEach((node) => {
      node.lastChild.textContent = user.name || "Admin";
    });
    const alertLink = document.querySelector(
      '.sidebar__nav a[href="Admin-notifications.html"]',
    );
    if (alertLink) {
      const notices = await api("notifications/read.php");
      const count = document.createElement("span");
      count.className = "unread-count";
      count.textContent = String(notices.unread_count);
      count.hidden = !notices.unread_count;
      alertLink.append(" ", count);
    }
    document
      .querySelectorAll(".stat__trend,.stat__note")
      .forEach((node) => node.remove());
    try {
      if (page === "admin-dashboard.html")
        return renderDashboardLive(await api("dashboard/stats.php"));
      if (page === "admin-bookings.html") {
        renderBookingsLive((await api("bookings/read.php")).bookings);
        const requestedBooking = new URLSearchParams(location.search).get("booking");
        const bookingId = requestedBooking || location.hash.match(/^#booking-(\d+)$/)?.[1];
        if (bookingId && /^[1-9]\d*$/.test(bookingId)) {
          document.querySelector(`[data-view-booking="${bookingId}"]`)?.click();
        }
        return;
      }
      if (page === "admin-customers.html")
        return renderCustomersLive((await api("customers/read.php")).customers);
      if (page === "admin-payments.html")
        return renderPaymentsLive((await api("payments/read.php")).payments);
      if (page === "admin-packages.html")
        return renderPackages(await api("packages/manage.php"));
    } catch (error) {
      document
        .querySelectorAll("[data-load-error]")
        .forEach((n) => (n.textContent = error.message));
    }
  }
  function renderDashboard(data) {
    const s = data.stats;
    for (const [id, value] of Object.entries({
      "stat-bookings": s.total_bookings,
      "stat-customers": s.total_customers,
      "stat-collected": money(s.total_collected),
      "stat-pending": s.pending_bookings,
    })) {
      const el = document.getElementById(id);
      if (el) el.textContent = value;
    }
    const rows = $("#recent-bookings-rows");
    if (rows)
      rows.innerHTML = data.recent_bookings.length
        ? data.recent_bookings
            .map(
              (b) =>
                `<tr><td>${b.booking_id}</td><td>${escapeHtml(b.customer_name)}</td><td>${escapeHtml(eventTypeLabel(b.event_type, b.other_event_type))}</td><td>${date(b.event_date)}</td><td>${statusBadge(b.status)}</td></tr>`,
            )
            .join("")
        : '<tr><td colspan="5">No bookings found.</td></tr>';
    const list = $("#popular-services-list");
    if (list)
      list.innerHTML =
        '<li class="svc svc--empty">No booking service history yet.</li>';
    const chart = $("#chart-line");
    if (chart) chart.setAttribute("points", "");
    const area = $("#chart-area");
    if (area) area.setAttribute("points", "");
    const dots = $("#chart-dots");
    if (dots) dots.replaceChildren();
    const labels = $("#chart-date-labels");
    if (labels) {
      labels.replaceChildren();
      const days = Array.from({ length: 7 }, (_, i) => {
        const d = new Date();
        d.setDate(d.getDate() - 6 + i);
        return d;
      });
      days.forEach((d, i) => {
        const t = document.createElementNS(
          "http://www.w3.org/2000/svg",
          "text",
        );
        t.setAttribute("x", String(50 + i * 80));
        t.setAttribute("y", "212");
        t.textContent = d.toLocaleDateString(undefined, {
          month: "short",
          day: "numeric",
        });
        labels.append(t);
      });
    }
  }
  function renderBookings(bookings) {
    const body = $("#booking-rows");
    if (!body) return;
    body.innerHTML = bookings.length
      ? bookings
          .map(
            (b) =>
              `<tr data-booking="${b.booking_id}"><td>${b.booking_id}</td><td>${escapeHtml(b.customer_name)}</td><td>${escapeHtml(eventTypeLabel(b.event_type, b.other_event_type))}</td><td>${escapeHtml(b.package_name || "—")}</td><td>${date(b.event_date)}</td><td>${statusBadge(b.status)}</td><td>${money(b.total_amount)}</td></tr>`,
          )
          .join("")
      : '<tr><td colspan="7">No bookings found.</td></tr>';
    document.querySelectorAll("[data-booking]").forEach((row) =>
      row.addEventListener("click", () => {
        const b = bookings.find(
          (x) => x.booking_id === Number(row.dataset.booking),
        );
        $("#booking-detail").textContent =
          `${b.customer_name} · ${b.event_name} · ${b.event_location} · ${date(b.event_date)} · ${money(b.total_amount)} total, ${money(b.amount_paid)} paid.`;
      }),
    );
    const s = {
      total: bookings.length,
      approved: bookings.filter((b) => b.status === "approved").length,
      pending: bookings.filter((b) => b.status === "pending").length,
      declined: bookings.filter((b) => b.status === "declined").length,
    };
    ["total", "approved", "pending", "declined"].forEach((k, i) => {
      const el = document.querySelectorAll(".booking-summary-stat")[i];
      if (el) el.textContent = s[k];
    });
  }
  function renderCustomers(bookings) {
    const customers = [
      ...new Map(bookings.map((b) => [b.customer_id, b])).values(),
    ];
    const body = $("#customer-rows");
    if (!body) return;
    body.innerHTML = customers.length
      ? customers
          .map(
            (c) =>
              `<tr><td>${c.customer_id}</td><td>${escapeHtml(c.customer_name)}</td><td>${escapeHtml(c.email)}</td><td>${escapeHtml(c.phone || "—")}</td><td>${escapeHtml(c.package_name || "—")}</td><td><span class="badge badge--active">Registered</span></td></tr>`,
          )
          .join("")
      : '<tr><td colspan="6">No customers registered yet.</td></tr>';
    if (!customers.length) {
      const detail = $("#customer-detail");
      if (detail) detail.textContent = "No customer records yet.";
    }
    const search = $("#customer-search");
    if (search)
      search.addEventListener("input", () =>
        body
          .querySelectorAll("tr")
          .forEach(
            (r) =>
              (r.hidden = !r.textContent
                .toLowerCase()
                .includes(search.value.toLowerCase())),
          ),
      );
  }
  function renderPayments(payments) {
    const body = $("#payment-rows");
    if (!body) return;
    body.innerHTML = payments.length
      ? payments
          .map(
            (p) =>
              `<tr><td>${p.payment_id}</td><td>${escapeHtml(p.customer_name)}</td><td>${escapeHtml(p.payment_method)}</td><td>${escapeHtml(p.package_name || "—")}</td><td>${date(p.payment_date)}</td><td>${statusBadge(p.payment_status)}</td><td>${money(p.amount)}</td></tr>`,
          )
          .join("")
      : '<tr><td colspan="7">No payments found.</td></tr>';
    const total = payments.reduce(
      (n, p) => n + (p.payment_status === "completed" ? Number(p.amount) : 0),
      0,
    );
    document.querySelectorAll(".payment-summary-stat").forEach((el, i) => {
      el.textContent =
        i === 0
          ? money(total)
          : i === 1
            ? String(
                payments.filter((p) => p.payment_status === "completed").length,
              )
            : i === 2
              ? money(
                  payments.reduce(
                    (n, p) => n + Number(p.remaining_balance || 0),
                    0,
                  ),
                )
              : "0.00";
    });
    if (!payments.length) {
      const detail = $("#payment-detail");
      if (detail) detail.textContent = "No payment records yet.";
    }
  }
  async function renderDashboardLive(data) {
    const s = data.stats;
    for (const [id, value] of Object.entries({
      "stat-bookings": s.total_bookings,
      "stat-completed": s.completed_payments,
      "stat-collected": money(s.total_collected),
      "stat-pending": s.pending_bookings,
      "stat-approved": s.approved_bookings,
      "stat-overdue": money(s.overdue_payments),
    })) {
      const el = document.getElementById(id);
      if (el) el.textContent = value;
    }
    const rows = $("#recent-bookings-rows");
    if (rows)
      rows.innerHTML = data.recent_bookings.length
        ? data.recent_bookings
            .map(
              (b) =>
                `<tr><td>${b.booking_id}</td><td>${escapeHtml(b.customer_name)}</td><td>${escapeHtml(eventTypeLabel(b.event_type, b.other_event_type))}</td><td>${date(b.event_date)}</td><td>${statusBadge(b.status)}</td></tr>`,
            )
            .join("")
        : '<tr><td colspan="5">No bookings found.</td></tr>';
    const list = $("#popular-services-list");
    if (list) {
      const popular = data.popular_services || [];
      list.innerHTML = popular.length
        ? popular
            .map(
              (service, i) => {
                const count = Number(service.bookings) || 0;
                return `<li class="svc svc--${(i % 5) + 1}"><span class="svc__rank" aria-hidden="true">${String(i + 1).padStart(2, "0")}</span><div class="svc__body"><small class="svc__category">${escapeHtml(service.category || "Other")}</small><strong class="svc__name">${escapeHtml(service.name)}</strong><span class="svc__count">${count.toLocaleString()} ${count === 1 ? "booking" : "bookings"}</span></div></li>`;
              },
            )
            .join("")
        : '<li class="svc svc--empty">No booking service history yet.</li>';
    }
    const map = new Map(
      data.booking_chart.map((x) => [x.day, Number(x.bookings)]),
    );
    const days = Array.from({ length: 7 }, (_, i) => {
      const d = new Date();
      d.setDate(d.getDate() - 6 + i);
      return d;
    });
    const values = days.map(
      (d) =>
        map.get(
          `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`,
        ) || 0,
    );
    const max = Math.max(1, ...values);
    const points = values
      .map((v, i) => `${50 + i * 80},${190 - (v / max) * 145}`)
      .join(" ");
    $("#chart-line")?.setAttribute("points", points);
    $("#chart-area")?.setAttribute("points", `${points} 530,190 50,190`);
    const dots = $("#chart-dots");
    if (dots) {
      dots.replaceChildren();
      values.forEach((v, i) => {
        if (!v) return;
        const c = document.createElementNS(
          "http://www.w3.org/2000/svg",
          "circle",
        );
        c.setAttribute("cx", String(50 + i * 80));
        c.setAttribute("cy", String(190 - (v / max) * 145));
        c.setAttribute("r", "4.5");
        dots.append(c);
      });
    }
    const labels = $("#chart-date-labels");
    if (labels) {
      labels.replaceChildren();
      days.forEach((d, i) => {
        const t = document.createElementNS(
          "http://www.w3.org/2000/svg",
          "text",
        );
        t.setAttribute("x", String(50 + i * 80));
        t.setAttribute("y", "212");
        t.textContent = d.toLocaleDateString(undefined, {
          month: "short",
          day: "numeric",
        });
        labels.append(t);
      });
    }
  }
  function renderBookingsLive(bookings) {
    const body = $("#booking-rows");
    if (!body) return;
    body.innerHTML = bookings.length
      ? bookings
          .map(
            (b) =>
              `<tr data-booking="${b.booking_id}"><td>${b.booking_id} ${sampleTag(b)}</td><td>${escapeHtml(b.customer_name)}</td><td>${escapeHtml(eventTypeLabel(b.event_type, b.other_event_type))}</td><td>${escapeHtml(b.package_name || "-")}</td><td>${date(b.event_date)}</td><td>${statusBadge(b.status)} <select class="form-select form-select-sm" data-status="${b.booking_id}" aria-label="Status for booking ${b.booking_id}"><option ${b.status === "pending" ? "selected" : ""}>pending</option><option ${b.status === "approved" ? "selected" : ""}>approved</option><option ${b.status === "declined" ? "selected" : ""}>declined</option><option ${b.status === "completed" ? "selected" : ""}>completed</option><option ${b.status === "cancelled" ? "selected" : ""}>cancelled</option></select><input type="date" class="form-control form-control-sm" data-due="${b.booking_id}" value="${b.payment_due_date || ""}" aria-label="Payment due date for booking ${b.booking_id}"><button type="button" class="btn btn-sm" data-save-booking="${b.booking_id}">Save</button> <button type="button" class="btn btn-sm" data-delete-booking="${b.booking_id}">Delete</button></td><td>${money(b.total_amount)}</td><td><button type="button" class="btn btn-sm booking-detail__view" data-view-booking="${b.booking_id}" aria-label="View details for booking ${b.booking_id}">View details</button></td></tr>`,
          )
          .join("")
      : '<tr><td colspan="8">No bookings found.</td></tr>';
    body.querySelectorAll("[data-view-booking]").forEach((button) =>
      button.addEventListener("click", () => {
        const bookingId = Number(button.dataset.viewBooking);
        const booking = bookings.find(
          (item) => Number(item.booking_id) === bookingId,
        );
        if (!booking) return;

        body.querySelectorAll("[data-view-booking]").forEach((viewButton) => {
          const isSelected = viewButton === button;
          viewButton.setAttribute("aria-pressed", String(isSelected));
          viewButton.closest("tr").classList.toggle("is-selected", isSelected);
        });

        const serviceGroups = Array.isArray(booking.service_groups)
          ? booking.service_groups
          : [];
        const serviceList = serviceGroups.length
          ? `<div class="booking-detail__service-groups">${serviceGroups
              .map(
                (group) => `
                  <section class="booking-detail__service-group">
                    <h4>${escapeHtml(group.category)}</h4>
                    <ul>
                      ${(Array.isArray(group.items) ? group.items : [])
                        .map((service) => {
                          const quantity =
                            Number(service.quantity) > 1
                              ? ` ×${Number(service.quantity)}`
                              : "";
                          const inclusionDetails = service.inclusion_details
                            ? ` — ${service.inclusion_details}`
                            : "";
                          const included =
                            Number(service.is_package_inclusion) === 1;
                          return `<li><span>${escapeHtml(`${service.name}${quantity}${inclusionDetails}`)}</span><small class="booking-detail__service-tag${included ? " booking-detail__service-tag--included" : ""}">${included ? "Included" : "Selected"}</small></li>`;
                        })
                        .join("")}
                    </ul>
                  </section>`,
              )
              .join("")}</div>`
          : '<p class="booking-detail__muted">No services listed.</p>';
        const specialRequests = booking.special_requests
          ? escapeHtml(booking.special_requests)
          : "None";

        $("#booking-detail").innerHTML = `
          <div class="booking-detail__hero">
            <div>
              <p class="booking-detail__eyebrow">Booking #${booking.booking_id}</p>
              <h3>${escapeHtml(booking.event_name || "Event booking")}</h3>
            </div>
            ${statusBadge(booking.status)}
          </div>
          <div class="booking-detail__sections">
            <section class="booking-detail__section">
              <h3>Customer</h3>
              <dl class="booking-detail__fields">
                <div><dt>Name</dt><dd>${escapeHtml(booking.customer_name || "—")}</dd></div>
                <div><dt>Email</dt><dd>${escapeHtml(booking.email || "—")}</dd></div>
                <div><dt>Phone</dt><dd>${escapeHtml(booking.phone || "—")}</dd></div>
              </dl>
            </section>
            <section class="booking-detail__section">
              <h3>Event</h3>
              <dl class="booking-detail__fields">
                <div><dt>Type</dt><dd>${escapeHtml(eventTypeLabel(booking.event_type, booking.other_event_type))}</dd></div>
                <div><dt>Date</dt><dd>${escapeHtml(date(booking.event_date))}</dd></div>
                <div><dt>Location</dt><dd>${escapeHtml(booking.event_location || "—")}</dd></div>
                <div><dt>Guest count</dt><dd>${escapeHtml(booking.guest_count || "—")}</dd></div>
              </dl>
            </section>
            <section class="booking-detail__section">
              <h3>Payment due date</h3>
              <dl class="booking-detail__fields">
                <div><dt>Due date</dt><dd>${escapeHtml(booking.payment_due_date ? date(booking.payment_due_date) : "Not set")}</dd></div>
              </dl>
            </section>
            <section class="booking-detail__section booking-detail__section--wide">
              <h3>Package &amp; services</h3>
              <p class="booking-detail__package">${escapeHtml(booking.package_name || "No package selected")}</p>
              ${serviceList}
            </section>
            <section class="booking-detail__section booking-detail__section--wide">
              <h3>Special requests</h3>
              <p class="booking-detail__requests">${specialRequests}</p>
            </section>
          </div>`;
      }),
    );
    body.querySelectorAll("[data-save-booking]").forEach((button) =>
      button.addEventListener("click", async () => {
        try {
          const key = button.dataset.saveBooking;
          const next = body.querySelector(`[data-status="${key}"]`).value;
          const current = bookings.find(
            (x) => x.booking_id === Number(key),
          )?.status;
          if (
            next !== current &&
            ["approved", "declined"].includes(next) &&
            !confirm(
              `Confirm changing booking #${key} to ${next}? The customer will be notified.`,
            )
          )
            return;
          await post("bookings/update.php", {
            booking_id: Number(key),
            status: next,
            payment_due_date:
              body.querySelector(`[data-due="${key}"]`).value || null,
          });
          location.reload();
        } catch (e) {
          alert(e.message);
        }
      }),
    );
    body.querySelectorAll("[data-delete-booking]").forEach((button) =>
      button.addEventListener("click", async () => {
        if (!confirm("Delete this booking?")) return;
        try {
          await post("bookings/delete.php", {
            booking_id: Number(button.dataset.deleteBooking),
          });
          location.reload();
        } catch (e) {
          alert(e.message);
        }
      }),
    );
    const realBookings = bookings.filter((b) => Number(b.is_sample) !== 1);
    const counts = [
      realBookings.length,
      ...["approved", "pending", "declined"].map(
        (s) => realBookings.filter((b) => b.status === s).length,
      ),
    ];
    document.querySelectorAll(".booking-summary-stat").forEach((el, i) => {
      el.textContent = counts[i] || 0;
    });
  }
  function renderCustomersLive(customers) {
    const body = $("#customer-rows");
    if (!body) return;
    body.innerHTML = customers.length
      ? customers
          .map(
            (c) =>
              `<tr data-customer="${c.customer_id}"><td>${c.customer_id} ${sampleTag(c)}</td><td>${escapeHtml(c.full_name)}</td><td>${escapeHtml(c.email)}</td><td>${escapeHtml(c.phone || "-")}</td><td>${Number(c.booking_count)}</td><td><span class="badge badge--active">Registered</span></td></tr>`,
          )
          .join("")
      : '<tr><td colspan="6">No customers registered yet.</td></tr>';
    const detail = $("#customer-detail");
    const show = (c) => {
      if (detail)
        detail.innerHTML = `<section><h2>Customer Details</h2><div class="cust-profile"><div class="cust-profile__info"><strong>${escapeHtml(c.full_name)}</strong><p>Customer ID: ${c.customer_id}</p></div></div><ul class="cust-contact"><li>${escapeHtml(c.email)}</li><li>${escapeHtml(c.phone || "-")}</li><li>${escapeHtml(c.address || "-")}</li></ul></section><section><h2>Customer Information</h2><dl class="kv"><div><dt>Full Name</dt><dd>${escapeHtml(c.full_name)}</dd></div><div><dt>Email</dt><dd>${escapeHtml(c.email)}</dd></div><div><dt>Phone</dt><dd>${escapeHtml(c.phone || "-")}</dd></div><div><dt>Address</dt><dd>${escapeHtml(c.address || "-")}</dd></div><div><dt>Registration Date</dt><dd>${date(c.created_at)}</dd></div></dl></section><section><h2>Account Status</h2><dl class="kv"><div><dt>Total Bookings</dt><dd>${c.booking_count}</dd></div><div><dt>Total Amount</dt><dd>${money(c.booking_total)}</dd></div></dl></section>`;
    };
    if (customers.length) show(customers[0]);
    body
      .querySelectorAll("[data-customer]")
      .forEach((row) =>
        row.addEventListener("click", () =>
          show(
            customers.find(
              (c) => c.customer_id === Number(row.dataset.customer),
            ),
          ),
        ),
      );
  }
  async function renderPaymentsLive(payments) {
    const body = $("#payment-rows");
    if (!body) return;
    const paymentFeedback = sessionStorage.getItem("nardeth-admin-payment-feedback");
    if (paymentFeedback) {
      sessionStorage.removeItem("nardeth-admin-payment-feedback");
      showAdminToast(paymentFeedback);
    }
    body.innerHTML = payments.length
      ? payments
          .map(
            (p) =>
              `<tr><td>${p.payment_id}</td><td>${escapeHtml(p.customer_name)}</td><td>${escapeHtml(p.payment_method)}</td><td>${escapeHtml(p.package_name || "-")}</td><td>${date(p.payment_date)}</td><td>${statusBadge(p.payment_status)}</td><td>${money(p.amount)}</td><td class="payment-actions-cell"><button type="button" class="btn btn-sm" data-view-payment="${p.payment_id}">View</button> <button type="button" class="btn btn-sm" data-edit-payment="${p.payment_id}">Edit</button></td></tr>`,
          )
          .join("")
      : '<tr><td colspan="8">No payments found.</td></tr>';
    const stats = (await api("dashboard/stats.php")).stats;
    document.querySelectorAll(".payment-summary-stat").forEach((el, i) => {
      el.textContent =
        [
          money(stats.total_collected),
          String(stats.completed_payments),
          money(stats.outstanding_balance),
          money(stats.overdue_payments),
        ][i] || "0";
    });
    const detail = $("#payment-detail");
    const show = (p) => {
      if (detail)
        detail.innerHTML = `<section><h2>Payment Details</h2><div class="cust-profile"><div class="cust-profile__info"><strong>Payment #${p.payment_id}</strong><p>${escapeHtml(p.customer_name)}</p></div></div><ul class="pay-meta"><li>${date(p.payment_date)}</li><li>Booking #${p.booking_id}</li></ul></section><section><h2>Payments Information</h2><dl class="kv"><div><dt>Payment Method</dt><dd>${escapeHtml(p.payment_method)}</dd></div><div><dt>Payment Date</dt><dd>${date(p.payment_date)}</dd></div><div><dt>Reference</dt><dd>${escapeHtml(p.reference_note || "-")}</dd></div></dl></section><section><h2>Payment Summary</h2><dl class="payment"><div><dt>Total Amount</dt><dd>${money(p.total_amount)}</dd></div><div><dt>Amount Paid</dt><dd>${money(Number(p.total_amount) - Number(p.remaining_balance))}</dd></div><div class="payment__due"><dt>Remaining Balance</dt><dd>${money(p.remaining_balance)}</dd></div></dl></section>`;
    };
    if (payments.length) {
      show(payments[0]);
      body.querySelectorAll("[data-view-payment]").forEach((button) =>
        button.addEventListener("click", (event) => {
          event.stopPropagation();
          const payment = payments.find(
            (item) => item.payment_id === Number(button.dataset.viewPayment),
          );
          if (payment) show(payment);
        }),
      );
      body
        .querySelectorAll("tr")
        .forEach((row, i) =>
          row.addEventListener("click", () => show(payments[i])),
        );
    }
    const form = $("#payment-create-form");
    if (form) {
      const selector = $("#payment-booking");
      const { bookings } = await api("bookings/read.php");
      let editingPayment = null;
      bookings
        .filter(
          (b) =>
            Number(b.is_sample) !== 1 &&
            Number(b.total_amount) > Number(b.amount_paid),
        )
        .forEach((b) =>
          selector.add(
            new Option(
              `#${b.booking_id} ${b.customer_name}: ${money(Number(b.total_amount) - Number(b.amount_paid))} due`,
              b.booking_id,
            ),
          ),
        );
      const status = form.querySelector('[name="payment_status"]');
      if (!status) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = "payment_id";
        form.append(input);
        const statusField = document.createElement("div");
        statusField.className = "col-12 payment-status-field";
        const statusLabel = document.createElement("label");
        statusLabel.htmlFor = "payment-status";
        statusLabel.textContent = "Payment status";
        const select = document.createElement("select");
        select.id = "payment-status";
        select.name = "payment_status";
        select.className = "form-select";
        select.innerHTML =
          '<option value="completed">Completed</option><option value="refunded">Refunded</option>';
        statusField.append(statusLabel, select);
        form.append(statusField);
      }
      const paymentStatusField = form.querySelector(".payment-status-field");
      if (paymentStatusField) paymentStatusField.hidden = true;
      const refreshEditingPreview = () => {
        if (!editingPayment) return;
        const selectedBooking = bookings.find(
          (booking) => Number(booking.booking_id) === Number(selector.value),
        );
        if (!selectedBooking) return;
        const total = Number(selectedBooking.total_amount) || 0;
        let paid = Number(selectedBooking.amount_paid) || 0;
        if (
          Number(selectedBooking.booking_id) === Number(editingPayment.booking_id) &&
          editingPayment.payment_status === "completed"
        ) {
          paid = Math.max(0, paid - Number(editingPayment.amount));
        }
        if (form.elements.payment_status.value === "completed") {
          paid += Number(form.elements.amount.value) || 0;
        }
        show({
          ...editingPayment,
          booking_id: selectedBooking.booking_id,
          customer_name: selectedBooking.customer_name,
          total_amount: total,
          remaining_balance: Math.max(0, total - paid),
          amount: Number(form.elements.amount.value) || 0,
          payment_method: form.elements.payment_method.value,
          payment_status: form.elements.payment_status.value,
          reference_note: form.elements.reference_note.value,
        });
      };
      selector.addEventListener("change", refreshEditingPreview);
      form.elements.amount.addEventListener("input", refreshEditingPreview);
      form.elements.payment_status.addEventListener("change", refreshEditingPreview);
      form.elements.payment_method.addEventListener("change", refreshEditingPreview);
      body.querySelectorAll("[data-edit-payment]").forEach((button) =>
        button.addEventListener("click", (event) => {
          event.stopPropagation();
          const p = payments.find(
            (x) => x.payment_id === Number(button.dataset.editPayment),
          );
          selector
            .querySelectorAll("option[data-edit-only-booking]")
            .forEach((option) => option.remove());
          bookings
            .filter((booking) => Number(booking.is_sample) !== 1 && Number(booking.total_amount) > 0)
            .forEach((booking) => {
              if ([...selector.options].some((option) => Number(option.value) === Number(booking.booking_id))) return;
              const balance = Number(booking.total_amount) - Number(booking.amount_paid);
              const label = balance > 0
                ? `${money(balance)} due`
                : "fully paid";
              const option = new Option(
                `#${booking.booking_id} ${booking.customer_name}: ${label}`,
                booking.booking_id,
              );
              option.dataset.editOnlyBooking = "true";
              selector.add(option);
            });
          editingPayment = p;
          form.elements.payment_id.value = p.payment_id;
          form.elements.booking_id.value = p.booking_id;
          form.elements.booking_id.disabled = false;
          form.elements.amount.value = p.amount;
          form.elements.payment_method.value = p.payment_method;
          form.elements.payment_status.value = p.payment_status;
          form.elements.reference_note.value = p.reference_note || "";
          paymentStatusField.hidden = false;
          refreshEditingPreview();
          form.scrollIntoView({ behavior: "smooth" });
        }),
      );
      form.addEventListener("reset", () =>
        setTimeout(() => {
          form.elements.payment_id.value = "";
          editingPayment = null;
          form.elements.booking_id.disabled = false;
          form.elements.payment_status.value = "completed";
          paymentStatusField.hidden = true;
          selector
            .querySelectorAll("option[data-edit-only-booking]")
            .forEach((option) => option.remove());
        }, 0),
      );
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const msg = $("#payment-form-message"),
          submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
          const data = Object.fromEntries(new FormData(form).entries());
          const updating = Boolean(data.payment_id);
          const recordingRefund =
            updating &&
            data.payment_status === "refunded" &&
            editingPayment?.payment_status !== "refunded";
          if (recordingRefund) {
            const refundMethod =
              data.payment_method === "gcash" ? "GCash" : "cash";
            const confirmed = await confirmAdminAction({
              title: "Confirm manual refund",
              message: `Confirm that you have already returned ${money(data.amount)} to the customer via ${refundMethod}. This only records the refund; the app will not send money. The amount will be added back to the booking's outstanding balance.`,
              confirmLabel: "Record refund",
              danger: true,
            });
            if (!confirmed) return;
          }
          await post(
            updating ? "payments/update.php" : "payments/create.php",
            data,
          );
          const successMessage = recordingRefund
            ? "Refund recorded. The payment status and booking balance were updated."
            : updating
              ? "Payment updated."
              : "Payment recorded.";
          msg.textContent = successMessage;
          if (recordingRefund) {
            sessionStorage.setItem(
              "nardeth-admin-payment-feedback",
              successMessage,
            );
          }
          location.reload();
        } catch (error) {
          msg.textContent = error.message;
          showAdminToast(error.message, "error");
        } finally {
          submit.disabled = false;
        }
      });
    }
  }
  function renderPackages(data) {
    const packages = data.packages,
      services = data.services;
    const grid = $(".pkg-grid");
    if (!grid) return;
    if (!packages.length) {
      grid.innerHTML = "<p>No packages are currently available.</p>";
      return;
    }
    const packageServiceNames = (p, includeDetails = false) => {
      const assignmentDetails = new Map(
        (p.service_details || []).map((item) => [
          Number(item.service_id),
          item,
        ]),
      );
      return (p.service_ids || [])
        .map((id) => {
          const service = services.find(
            (item) => Number(item.service_id) === Number(id),
          );
          if (!service) return "";
          const assignment = assignmentDetails.get(Number(id));
          return `${service.name}${Number(service.is_sample) ? " (SAMPLE)" : ""}${includeDetails && assignment && Number(assignment.quantity) > 1 ? ` ×${assignment.quantity}` : ""}${includeDetails && assignment?.inclusion_details ? ` — ${assignment.inclusion_details}` : ""}${includeDetails && !Number(service.is_active) ? " (inactive)" : ""}`;
        })
        .filter(Boolean);
    };
    const renderPackageInclusions = (container, p) => {
      const names = packageServiceNames(p, true);
      container.innerHTML = names.length
        ? `<ul class="incl">${names.map((name) => `<li>${escapeHtml(name)}</li>`).join("")}</ul>`
        : "<p>No package services recorded yet.</p>";
    };
    const cards = [...grid.querySelectorAll(".pkg-card")];
    packages.forEach((p, i) => {
      let card = cards[i];
      if (!card) {
        card = document.createElement("article");
        card.className = "pkg-card";
        grid.append(card);
      }
      const title = $("h2", card),
        price = $(".pkg-card__price", card),
        desc = $(".pkg-card__tag", card),
        inclusions = $(".incl-grid", card);
      if (title) title.textContent = p.name;
      if (price) price.textContent = money(p.price);
      if (desc) desc.textContent = p.description || "";
      if (inclusions) renderPackageInclusions(inclusions, p);
    });
    cards.slice(packages.length).forEach((c) => c.remove());
    const serviceForm = $("#service-form");
    const serviceBody = $("#service-management-rows");
    const renderServiceRows = () => {
      if (!serviceBody) return;
      serviceBody.innerHTML =
        services
          .map(
            (s) =>
              `<tr><td>${escapeHtml(s.name)} ${sampleTag(s)}</td><td>${escapeHtml(s.description || "")}</td><td>${escapeHtml(s.category || "Other")}</td><td>${money(s.price)}</td><td>${Number(s.is_active) ? "Available" : "Inactive"}</td><td>${Number(s.is_customer_selectable) ? "Selectable" : "Hidden"}</td><td class="service-actions-cell"><div class="service-management-actions"><button type="button" class="btn btn-sm" data-edit-service="${s.service_id}" ${Number(s.is_sample) ? "disabled" : ""}>Edit</button><button type="button" class="btn btn-sm" data-toggle-service="${s.service_id}" data-active="${s.is_active}" ${Number(s.is_sample) ? "disabled" : ""}>${Number(s.is_active) ? "Deactivate" : "Activate"}</button><button type="button" class="btn btn-sm btn-danger" data-delete-service="${s.service_id}" ${Number(s.is_sample) ? "disabled" : ""}>Delete</button></div></td></tr>`,
          )
          .join("") || '<tr><td colspan="7">No services yet.</td></tr>';
    };
    renderServiceRows();
    serviceBody?.addEventListener("click", async (event) => {
      const button = event.target.closest("button");
      if (!button || !serviceBody.contains(button)) return;
      if (button.matches("[data-edit-service]")) {
        const service = services.find(
          (item) => Number(item.service_id) === Number(button.dataset.editService),
        );
        if (!service || !serviceForm) return;
        for (const key of [
          "service_id",
          "name",
          "description",
          "category",
          "price",
          "is_active",
          "is_customer_selectable",
        ])
          serviceForm.elements[key].value = service[key] ?? "";
        serviceForm.scrollIntoView({ behavior: "smooth" });
        return;
      }
      if (button.matches("[data-delete-service]")) {
        const service = services.find(
          (item) =>
            Number(item.service_id) === Number(button.dataset.deleteService),
        );
        if (!service) return;
        const confirmed = await confirmAdminAction({
          title: "Delete service?",
          message: `Delete “${service.name}”? It will be removed from packages. Existing booking records will keep their saved service details.`,
          confirmLabel: "Delete",
          danger: true,
        });
        if (!confirmed) return;
        try {
          await post("services/delete.php", {
            service_id: Number(service.service_id),
          });
          const deletedId = Number(service.service_id);
          button.closest("tr")?.remove();
          const serviceIndex = services.findIndex(
            (item) => Number(item.service_id) === deletedId,
          );
          if (serviceIndex >= 0) services.splice(serviceIndex, 1);
          if (!services.length)
            serviceBody.innerHTML = '<tr><td colspan="7">No services yet.</td></tr>';
          packages.forEach((item) => {
            item.service_ids = (item.service_ids || []).filter(
              (id) => Number(id) !== deletedId,
            );
            item.service_details = (item.service_details || []).filter(
              (entry) => Number(entry.service_id) !== deletedId,
            );
          });
          document
            .querySelector(`#package-service-options input[value="${deletedId}"]`)
            ?.closest("label")
            ?.remove();
          showAdminToast("Service deleted.");
        } catch (error) {
          showAdminToast(error.message, "error");
        }
        return;
      }
      if (button.matches("[data-toggle-service]")) {
        const service = services.find(
          (item) =>
            Number(item.service_id) === Number(button.dataset.toggleService),
        );
        if (!service) return;
        const activating = !Number(service.is_active);
        const confirmed = await confirmAdminAction({
          title: `${activating ? "Activate" : "Deactivate"} service?`,
          message: `${activating ? "Activate" : "Deactivate"} “${service.name}”?`,
          confirmLabel: activating ? "Activate" : "Deactivate",
        });
        if (!confirmed) return;
        try {
          await post("services/save.php", {
            ...service,
            is_active: Number(!Number(service.is_active)),
          });
          service.is_active = Number(!Number(service.is_active));
          const row = button.closest("tr");
          if (row) {
            row.cells[4].textContent = Number(service.is_active)
              ? "Available"
              : "Inactive";
            button.dataset.active = String(service.is_active);
            button.textContent = Number(service.is_active)
              ? "Deactivate"
              : "Activate";
          }
          const packageCheckbox = document.querySelector(
            `#package-service-options input[value="${service.service_id}"]`,
          );
          if (packageCheckbox) {
            packageCheckbox.disabled =
              !Number(service.is_active) || Number(service.is_sample) === 1;
          }
          showAdminToast(
            Number(service.is_active)
              ? "Service activated."
              : "Service deactivated.",
          );
        } catch (error) {
          showAdminToast(error.message, "error");
        }
      }
    });
    if (serviceForm) {
      serviceForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        try {
          const isEditing = Boolean(serviceForm.elements.service_id.value);
          const serviceName = serviceForm.elements.name.value.trim();
          const confirmed = await confirmAdminAction({
            title: isEditing ? "Save service changes?" : "Add this service?",
            message: isEditing
              ? `Save changes to “${serviceName}”?`
              : `Add “${serviceName}” to the service list?`,
            confirmLabel: isEditing ? "Save changes" : "Add service",
          });
          if (!confirmed) return;
          const saved = await post(
            "services/save.php",
            Object.fromEntries(new FormData(serviceForm).entries()),
          );
          const serviceValues = {
            name: serviceName,
            description: serviceForm.elements.description.value.trim(),
            category: serviceForm.elements.category.value,
            price: Number(serviceForm.elements.price.value),
            is_active: Number(serviceForm.elements.is_active.value),
            is_customer_selectable: Number(
              serviceForm.elements.is_customer_selectable.value,
            ),
          };
          if (isEditing) {
            const service = services.find(
              (item) => Number(item.service_id) === Number(saved.service_id),
            );
            if (!service) {
              showAdminToast(
                "Service saved, but its row could not be updated. Reload the page to see the changes.",
                "error",
              );
              return;
            }
            Object.assign(service, serviceValues);
            const row = serviceBody
              ?.querySelector(`[data-edit-service="${service.service_id}"]`)
              ?.closest("tr");
            if (row) {
              row.cells[0].textContent = service.name;
              row.cells[1].textContent = service.description || "";
              row.cells[2].textContent = service.category || "Other";
              row.cells[3].textContent = money(service.price);
              row.cells[4].textContent = Number(service.is_active)
                ? "Available"
                : "Inactive";
              row.cells[5].textContent = Number(service.is_customer_selectable)
                ? "Selectable"
                : "Hidden";
              const toggleButton = row.querySelector("[data-toggle-service]");
              if (toggleButton) {
                toggleButton.dataset.active = String(service.is_active);
                toggleButton.textContent = Number(service.is_active)
                  ? "Deactivate"
                  : "Activate";
              }
            }
          } else {
            services.push({
              service_id: Number(saved.service_id),
              ...serviceValues,
              is_sample: 0,
            });
            services.sort(
              (a, b) =>
                String(a.category || "Other").localeCompare(
                  String(b.category || "Other"),
                ) || String(a.name).localeCompare(String(b.name)),
            );
            renderServiceRows();
            renderPackageServiceOptions();
            serviceForm.reset();
          }
          showAdminToast(isEditing ? "Service updated." : "Service added.");
        } catch (error) {
          showAdminToast(error.message, "error");
        }
      });
      serviceForm.addEventListener("reset", () =>
        setTimeout(() => {
          serviceForm.elements.service_id.value = "";
          serviceForm.elements.is_active.value = "1";
          serviceForm.elements.is_customer_selectable.value = "1";
        }, 0),
      );
    }
    const options = $("#package-service-options");
    const search = $("#package-service-search");
    const filterPackageServiceOptions = () => {
      if (!options) return;
      const query = search?.value.trim().toLocaleLowerCase() || "";
      options.querySelectorAll(".service-option").forEach((label) => {
        label.hidden = !label.textContent.toLocaleLowerCase().includes(query);
      });
      options
        .querySelectorAll(".package-service-category")
        .forEach((group) => {
          group.hidden = !group.querySelector(
            ".service-option:not([hidden])",
          );
        });
    };
    const renderPackageServiceOptions = () => {
      if (!options) return;
      const selectedIds = new Set(
        [...options.querySelectorAll('input[name="service_ids"]:checked')].map(
          (input) => Number(input.value),
        ),
      );
      const serviceGroups = new Map();
      services.forEach((service) => {
        const category = service.category || "Other";
        if (!serviceGroups.has(category)) serviceGroups.set(category, []);
        serviceGroups.get(category).push(service);
      });
      options.innerHTML = serviceGroups.size
        ? [...serviceGroups.entries()]
            .sort(([a], [b]) => a.localeCompare(b))
            .map(
              ([category, items]) =>
                `<section class="package-service-category"><h3>${escapeHtml(category)}</h3><div class="package-service-category__items">${items
                  .map(
                    (service) =>
                      `<label class="service-option"><input type="checkbox" name="service_ids" value="${service.service_id}" ${Number(service.is_active) && !Number(service.is_sample) ? "" : "disabled"}> <span><strong>${escapeHtml(service.name)} ${sampleTag(service)}</strong>${service.description ? `<small>${escapeHtml(service.description)}</small>` : ""}${Number(service.is_active) ? "" : "<small>Inactive</small>"}</span></label>`,
                  )
                  .join("")}</div></section>`,
            )
            .join("")
        : "<p>Add services before assigning package inclusions.</p>";
      options
        .querySelectorAll('input[name="service_ids"]')
        .forEach((input) => {
          input.checked = selectedIds.has(Number(input.value));
        });
      filterPackageServiceOptions();
    };
    if (options) {
      renderPackageServiceOptions();
      search?.addEventListener("input", filterPackageServiceOptions);
    }
    const packageBody = $("#package-management-rows");
    if (packageBody) {
      packageBody.innerHTML = packages
        .map(
          (p) =>
            `<tr><td>${escapeHtml(p.name)}</td><td>${money(p.price)}</td><td>${Number(p.is_active) ? "Available" : "Inactive"}</td><td>${escapeHtml(
              packageServiceNames(p).join(", ") || "—",
            )}</td><td><button type="button" class="btn btn-sm" data-edit-package="${p.package_id}">Edit</button> <button type="button" class="btn btn-sm" data-toggle-package="${p.package_id}">${Number(p.is_active) ? "Deactivate" : "Activate"}</button></td></tr>`,
        )
        .join("");
    }
    const packageForm = $("#package-form");
    if (packageForm) {
      const selector = $("#package-selector");
      packages.forEach((p) => {
        const option = new Option(p.name, String(p.package_id));
        selector?.add(option);
      });
      const loadPackage = () => {
        const p = packages.find(
          (item) => Number(item.package_id) === Number(selector?.value),
        );
        if (!p) {
          packageForm.reset();
          packageForm.elements.package_id.value = "";
          return;
        }
        for (const key of [
          "package_id",
          "name",
          "description",
          "price",
          "is_active",
        ])
          packageForm.elements[key].value = p[key] ?? "";
        packageForm
          .querySelectorAll('[name="service_ids"]')
          .forEach(
            (box) => (box.checked = p.service_ids.includes(Number(box.value))),
          );
        $("#package-form-message").textContent = `Editing ${p.name}.`;
        packageForm.scrollIntoView({ behavior: "smooth", block: "center" });
      };
      selector?.addEventListener("change", loadPackage);
      $("#cancel-package-edit")?.addEventListener("click", () => {
        selector.value = "";
        packageForm.reset();
        packageForm.elements.package_id.value = "";
        packageForm
          .querySelectorAll('[name="service_ids"]')
          .forEach((box) => (box.checked = false));
        $("#package-form-message").textContent = "Package selection cleared.";
      });
      packageForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        if (!packageForm.elements.package_id.value) {
          $("#package-form-message").textContent =
            "Choose one of the three packages first.";
          return;
        }
        const packageName = packageForm.elements.name.value.trim();
        const confirmed = await confirmAdminAction({
          title: "Save package changes?",
          message: `Save the included offers and details for “${packageName}”?`,
          confirmLabel: "Save changes",
        });
        if (!confirmed) return;
        const payload = Object.fromEntries(new FormData(packageForm).entries());
        payload.service_ids = [
          ...packageForm.querySelectorAll('[name="service_ids"]:checked'),
        ].map((x) => Number(x.value));
        try {
          const result = await post("packages/save.php", payload);
          const updatedPackage = packages.find(
            (item) => Number(item.package_id) === Number(result.package_id),
          );
          if (!updatedPackage) {
            showAdminToast(
              "Package saved, but its preview could not update. Reload the page to see the changes.",
              "error",
            );
            return;
          }
          Object.assign(updatedPackage, {
            description: String(payload.description || "").trim(),
            price: Number(payload.price),
            is_active: Number(payload.is_active),
            service_ids: payload.service_ids,
            service_details: payload.service_ids.map((service_id) => ({
              service_id,
              quantity: 1,
              inclusion_details: null,
            })),
          });
          const card = [...grid.querySelectorAll(".pkg-card")].find(
            (item) => $("h2", item)?.textContent === updatedPackage.name,
          );
          if (card) {
            const description = $(".pkg-card__tag", card);
            const price = $(".pkg-card__price", card);
            if (description)
              description.textContent = updatedPackage.description || "";
            if (price) price.textContent = money(updatedPackage.price);
            const inclusions = $(".incl-grid", card);
            if (inclusions)
              renderPackageInclusions(inclusions, updatedPackage);
          }
          const row = packageBody
            ?.querySelector(
              `[data-edit-package="${updatedPackage.package_id}"]`,
            )
            ?.closest("tr");
          if (row) {
            row.cells[1].textContent = money(updatedPackage.price);
            row.cells[2].textContent = Number(updatedPackage.is_active)
              ? "Available"
              : "Inactive";
            row.cells[3].textContent =
              packageServiceNames(updatedPackage).join(", ") || "—";
            const toggleButton = row.querySelector("[data-toggle-package]");
            if (toggleButton) {
              toggleButton.textContent = Number(updatedPackage.is_active)
                ? "Deactivate"
                : "Activate";
            }
          }
          showAdminToast(`${packageName} package updated.`);
        } catch (error) {
          showAdminToast(error.message, "error");
        }
      });
      packageBody?.querySelectorAll("[data-edit-package]").forEach((button) =>
        button.addEventListener("click", () => {
          selector.value = button.dataset.editPackage;
          selector.dispatchEvent(new Event("change"));
        }),
      );
      packageBody?.querySelectorAll("[data-toggle-package]").forEach((button) =>
        button.addEventListener("click", async () => {
          const p = packages.find(
            (x) => x.package_id === Number(button.dataset.togglePackage),
          );
          if (
            !confirm(
              `${Number(p.is_active) ? "Deactivate" : "Activate"} ${p.name}?`,
            )
          )
            return;
          try {
            await post("packages/save.php", {
              ...p,
              is_active: Number(!Number(p.is_active)),
            });
            reloadKeepingPackageScroll();
          } catch (e) {
            alert(e.message);
          }
        }),
      );
    }
  }
  async function logoutLinks() {
    document.addEventListener("click", async (event) => {
      const link = event.target.closest("[data-logout]");
      if (!link) return;
      event.preventDefault();
      const confirmed = await confirmAdminAction({
        title: "Log out?",
        message: "Are you sure you want to log out of your account?",
        confirmLabel: "Log out",
      });
      if (!confirmed) return;
      try {
        await post("auth/logout.php", {});
      } finally {
        location.href = "log-in.html";
      }
    }, true);
  }
  function setupAdminNavigation() {
    const sidebar = $(".sidebar");
    if (!sidebar) return;
    const nav = $(".sidebar__nav", sidebar);
    if (!nav) return;

    if (!nav.id) nav.id = "admin-navigation";
    const toggle = document.createElement("button");
    toggle.className = "sidebar__toggle";
    toggle.type = "button";
    toggle.setAttribute("aria-controls", nav.id);
    toggle.setAttribute("aria-expanded", "false");
    toggle.setAttribute("aria-label", "Open admin navigation");
    toggle.innerHTML =
      '<span class="sidebar__toggle-icon" aria-hidden="true"></span><span>Menu</span>';
    sidebar.insertBefore(toggle, nav);

    const backdrop = document.createElement("div");
    backdrop.className = "sidebar__backdrop";
    backdrop.setAttribute("aria-hidden", "true");
    sidebar.insertBefore(backdrop, nav);

    sidebar.classList.add("has-mobile-navigation");

    const logout = $(".sidebar__logout", sidebar);
    const label = toggle.querySelector("span:last-child");
    const setMenuOpen = (open) => {
      const responsive = window.innerWidth <= 991;
      const isOpen = responsive && open;
      sidebar.classList.toggle("is-open", isOpen);
      toggle.setAttribute("aria-expanded", String(isOpen));
      toggle.setAttribute(
        "aria-label",
        isOpen ? "Close admin navigation" : "Open admin navigation",
      );
      label.textContent = isOpen ? "Close" : "Menu";
      nav.setAttribute("aria-hidden", String(responsive && !isOpen));
      if (logout)
        logout.setAttribute("aria-hidden", String(responsive && !isOpen));
    };

    const closeMenu = () => {
      setMenuOpen(false);
    };

    setMenuOpen(false);
    toggle.addEventListener("click", () => {
      const expanded = toggle.getAttribute("aria-expanded") === "true";
      setMenuOpen(!expanded);
    });
    backdrop.addEventListener("click", () => {
      closeMenu();
      toggle.focus();
    });
    sidebar.addEventListener("click", (event) => {
      if (
        window.innerWidth <= 991 &&
        event.target.closest(".sidebar__nav a, .sidebar__logout")
      ) {
        closeMenu();
      }
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && sidebar.classList.contains("is-open")) {
        closeMenu();
        toggle.focus();
      }
    });
    window.addEventListener("resize", () => {
      closeMenu();
    });
  }
  function setupCustomerNavigation() {
    const header = $(".site-header");
    if (!header) return;
    const nav = $(".site-navigation", header);
    if (!nav) return;

    if (!nav.id) nav.id = "customer-navigation";
    const existingToggle = $(".navbar-toggler", header);
    const toggle = existingToggle || document.createElement("button");
    const originalToggle = existingToggle
      ? {
          className: existingToggle.className,
          innerHTML: existingToggle.innerHTML,
          dataBsToggle: existingToggle.getAttribute("data-bs-toggle"),
          dataBsTarget: existingToggle.getAttribute("data-bs-target"),
          ariaLabel: existingToggle.getAttribute("aria-label"),
          ariaControls: existingToggle.getAttribute("aria-controls"),
          ariaExpanded: existingToggle.getAttribute("aria-expanded"),
        }
      : null;

    toggle.type = "button";
    if (!existingToggle) toggle.className = "customer-navigation__toggle";
    nav.parentElement.insertBefore(toggle, nav);
    const backdrop = document.createElement("div");
    backdrop.className = "customer-navigation__backdrop";
    backdrop.setAttribute("aria-hidden", "true");
    header.append(backdrop);

    header.classList.add("has-customer-mobile-navigation");

    let responsiveMode = null;
    const accountButton = $(".account-menu-button", nav);
    const accountMenu = $(".account-menu", nav);
    const updateNavigationOffset = () => {
      const offset = Math.max(0, header.getBoundingClientRect().bottom);
      header.style.setProperty("--customer-navigation-offset", `${offset}px`);
    };
    const syncResponsiveMode = (responsive) => {
      if (responsiveMode !== responsive) {
        responsiveMode = responsive;
        if (responsive) {
          toggle.className = "customer-navigation__toggle";
          toggle.removeAttribute("data-bs-toggle");
          toggle.removeAttribute("data-bs-target");
          toggle.setAttribute("aria-controls", nav.id);
          toggle.innerHTML =
            '<span class="customer-navigation__toggle-icon" aria-hidden="true"></span>';
        } else if (originalToggle) {
          toggle.className = originalToggle.className;
          toggle.innerHTML = originalToggle.innerHTML;
          if (originalToggle.dataBsToggle === null)
            toggle.removeAttribute("data-bs-toggle");
          else toggle.setAttribute("data-bs-toggle", originalToggle.dataBsToggle);
          if (originalToggle.dataBsTarget === null)
            toggle.removeAttribute("data-bs-target");
          else toggle.setAttribute("data-bs-target", originalToggle.dataBsTarget);
          if (originalToggle.ariaLabel === null)
            toggle.removeAttribute("aria-label");
          else toggle.setAttribute("aria-label", originalToggle.ariaLabel);
          if (originalToggle.ariaControls === null)
            toggle.removeAttribute("aria-controls");
          else toggle.setAttribute("aria-controls", originalToggle.ariaControls);
          if (originalToggle.ariaExpanded === null)
            toggle.removeAttribute("aria-expanded");
          else toggle.setAttribute("aria-expanded", originalToggle.ariaExpanded);
        }
      }

      if (accountButton && accountMenu) {
        accountButton.hidden = responsive;
        accountMenu.hidden = !responsive;
        accountButton.setAttribute("aria-expanded", "false");
      }
    };

    const setMenuOpen = (open) => {
      const responsive = window.innerWidth <= 991;
      updateNavigationOffset();
      syncResponsiveMode(responsive);
      const isOpen = responsive && open;
      header.classList.toggle("is-customer-navigation-open", isOpen);
      nav.setAttribute("aria-hidden", String(responsive && !isOpen));
      if (responsive) {
        toggle.setAttribute("aria-expanded", String(isOpen));
        toggle.setAttribute(
          "aria-label",
          isOpen ? "Close customer navigation" : "Open customer navigation",
        );
      }
    };

    const closeMenu = () => setMenuOpen(false);
    setMenuOpen(false);
    toggle.addEventListener("click", () => {
      if (window.innerWidth > 991) return;
      const expanded = toggle.getAttribute("aria-expanded") === "true";
      setMenuOpen(!expanded);
    });
    backdrop.addEventListener("click", () => {
      closeMenu();
      toggle.focus();
    });
    header.addEventListener("click", (event) => {
      if (
        window.innerWidth <= 991 &&
        event.target.closest(".site-navigation a, .site-navigation button")
      ) {
        closeMenu();
      }
    });
    document.addEventListener("keydown", (event) => {
      if (
        event.key === "Escape" &&
        header.classList.contains("is-customer-navigation-open")
      ) {
        closeMenu();
        toggle.focus();
      }
    });
    window.addEventListener("resize", closeMenu);
    window.addEventListener("scroll", () => {
      if (header.classList.contains("is-customer-navigation-open"))
        updateNavigationOffset();
    }, { passive: true });
  }
  setupBookingPopover();
  document.addEventListener("DOMContentLoaded", async () => {
    enablePasswordToggles();
    if (document.body.classList.contains("admin")) {
      const adminNav = $(".sidebar__nav");
      if (
        adminNav &&
        !adminNav.querySelector('a[href="Admin-appointments.html"]')
      ) {
        const link = document.createElement("a");
        link.href = "Admin-appointments.html";
        link.innerHTML =
          '<span class="ico" aria-hidden="true">🗓️</span>Appointment Management';
        const bookings = adminNav.querySelector(
          'a[href="Admin-bookings.html"]',
        );
        bookings ? bookings.after(link) : adminNav.append(link);
      }
      setupAdminNavigation();
    }
    await authForms();
    await logoutLinks();
    await customerTools();
    if (
      !document.body.classList.contains("admin") &&
      !document.body.classList.contains("embedded-booking-auth")
    )
      setupCustomerNavigation();
    await profilePage();
    await customerBookingsPage();
    await customerPaymentsPage();
    await notificationsPage();
    await customerCatalog();
    await customerAppointmentsPage();
    await adminAppointmentsPage();
    if ($("#reservation-form")) await bookingForm();
    if (document.body.classList.contains("admin")) await adminPage();
    if (location.pathname.toLowerCase().endsWith("/admin-packages.html"))
      restorePackageScroll();
    if (new URLSearchParams(location.search).get("openBooking") === "1") {
      history.replaceState(null, "", location.pathname + location.hash);
      const bookingPopover = $("#booking-popover");
      if (bookingPopover?.showPopover) bookingPopover.showPopover();
    }
  });
})();
