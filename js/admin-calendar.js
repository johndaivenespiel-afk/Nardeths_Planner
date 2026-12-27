(() => {
  "use strict";

  const API_ROOT = "../backend";
  const $ = (selector, scope = document) => scope.querySelector(selector);
  const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];
  const form = $("#activity-form");
  const grid = $("#calendar-grid");
  if (!form || !grid) return;

  const state = {
    date: new Date(),
    view: "month",
    categories: [],
    bookingOptions: [],
    events: [],
    upcoming: [],
    eventByKey: new Map(),
    filter: { search: "", categoryId: "", status: "" },
    loadingId: 0,
  };
  let csrfToken = "";
  let resolveConfirmation = null;

  const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (character) => ({
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#39;",
    })[character]);

  const toIsoDate = (date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;

  const localDate = (value) => {
    const [year, month, day] = String(value).slice(0, 10).split("-").map(Number);
    return new Date(year, month - 1, day);
  };

  const shiftDate = (date, days) => {
    const shifted = new Date(date);
    shifted.setDate(shifted.getDate() + days);
    return shifted;
  };

  const dayKey = (date) => toIsoDate(date);

  function showFeedback(message, kind = "success") {
    const activeDialog = document.querySelector("dialog[open]");
    window.showAdminToast(message, kind, activeDialog || document.body);
  }

  async function request(path, options = {}) {
    const headers = {
      Accept: "application/json",
      ...(options.body ? { "Content-Type": "application/json", "X-CSRF-Token": csrfToken } : {}),
      ...options.headers,
    };
    const response = await fetch(`${API_ROOT}/${path}`, {
      ...options,
      headers,
      credentials: "same-origin",
    });
    const result = await response.json().catch(() => ({}));
    if (response.status === 401) {
      location.href = "log-in.html";
      throw new Error("Your session has ended. Please sign in again.");
    }
    if (response.status === 403) {
      throw new Error("Only an administrator can use the Calendar of Activities.");
    }
    if (!response.ok) throw new Error(result.error || "The calendar request failed.");
    return result;
  }

  async function requireAdmin() {
    const response = await fetch(`${API_ROOT}/auth/session.php`, { credentials: "same-origin" });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.user || result.user.role !== "admin") {
      location.href = "log-in.html";
      return false;
    }
    csrfToken = result.csrf_token || "";
    return true;
  }

  function eventTypeLabel(eventType, otherEventType = null) {
    if (eventType === "others" && otherEventType) return otherEventType;
    return ({
      wedding: "Wedding Reception",
      birthday: "Birthday Celebration",
      debut: "Debut",
      fiesta: "Fiesta",
      others: "Other Event",
    })[eventType] || "Customer Event";
  }

  function appointmentPurposeLabel(purpose, customPurpose = null) {
    if (purpose === "other" && customPurpose) return customPurpose;
    return ({
      wedding_consultation: "Wedding Consultation",
      catering_inquiry: "Catering Services Inquiry",
      decoration_consultation: "Decoration Consultation",
      package_inquiry: "Package Inquiry",
      event_planning: "Event Planning Meeting",
      other: "Customer Consultation",
    })[purpose] || "Customer Consultation";
  }

  function matchingCategoryId(name) {
    const normalized = name.toLocaleLowerCase();
    return state.categories.find((category) => category.category_name.toLocaleLowerCase() === normalized)?.category_id || "";
  }

  function normalizeActivity(activity) {
    return {
      key: `activity-${activity.activity_id}`,
      source: "activity",
      id: Number(activity.activity_id),
      title: activity.title,
      description: activity.description || "",
      categoryId: String(activity.category_id),
      categoryName: activity.category_name,
      categoryGroup: activity.category_group,
      date: activity.activity_date,
      startTime: String(activity.start_time || "").slice(0, 5),
      endTime: String(activity.end_time || "").slice(0, 5),
      location: activity.location || "",
      status: activity.status,
      bookingId: activity.booking_id ? Number(activity.booking_id) : null,
      relatedBooking: activity.booking_id
        ? {
            booking_id: Number(activity.booking_id),
            event_type: activity.related_event_type,
            other_event_type: activity.related_other_event_type,
            event_date: activity.related_event_date,
            event_location: activity.related_event_location,
            status: activity.related_booking_status,
          }
        : null,
      createdAt: activity.created_at,
    };
  }

  function normalizeBooking(booking) {
    const title = eventTypeLabel(booking.event_type, booking.other_event_type);
    return {
      key: `booking-${booking.booking_id}`,
      source: "booking",
      id: Number(booking.booking_id),
      bookingId: Number(booking.booking_id),
      title,
      description: "This customer event is synchronized from its booking record.",
      categoryId: String(matchingCategoryId(title) || matchingCategoryId("Other Events")),
      categoryName: title,
      categoryGroup: "Customer Events",
      date: booking.event_date,
      startTime: "",
      endTime: "",
      location: booking.event_location || "",
      status: booking.status,
      bookingStatus: booking.status,
      relatedBooking: {
        booking_id: Number(booking.booking_id),
        event_type: booking.event_type,
        other_event_type: booking.other_event_type,
        event_date: booking.event_date,
        event_location: booking.event_location,
        status: booking.status,
      },
    };
  }

  function normalizeAppointment(appointment) {
    return {
      key: `appointment-${appointment.appointment_id}`,
      source: "appointment",
      id: Number(appointment.appointment_id),
      title: appointmentPurposeLabel(appointment.appointment_purpose, appointment.appointment_purpose_custom),
      description: "This consultation is synchronized from its appointment record.",
      categoryId: String(matchingCategoryId("Customer Consultation")),
      categoryName: "Customer Consultation",
      categoryGroup: "Appointments",
      date: appointment.appointment_date,
      startTime: String(appointment.appointment_time || "").slice(0, 5),
      endTime: "",
      location: appointment.appointment_type === "online" ? "Online consultation" : "In-person consultation",
      appointmentType: appointment.appointment_type,
      status: appointment.status,
      appointmentId: Number(appointment.appointment_id),
    };
  }

  function viewRange() {
    const focus = new Date(state.date.getFullYear(), state.date.getMonth(), state.date.getDate());
    if (state.view === "day") return [focus, focus];
    if (state.view === "week") {
      const start = shiftDate(focus, -focus.getDay());
      return [start, shiftDate(start, 6)];
    }
    const monthStart = new Date(focus.getFullYear(), focus.getMonth(), 1);
    const gridStart = shiftDate(monthStart, -monthStart.getDay());
    const monthEnd = new Date(focus.getFullYear(), focus.getMonth() + 1, 0);
    const gridEnd = shiftDate(monthEnd, 6 - monthEnd.getDay());
    return [gridStart, gridEnd];
  }

  function requestRange() {
    const [visibleStart, visibleEnd] = viewRange();
    const monthStart = new Date(state.date.getFullYear(), state.date.getMonth(), 1);
    const monthEnd = new Date(state.date.getFullYear(), state.date.getMonth() + 1, 0);
    return [
      new Date(Math.min(visibleStart.getTime(), monthStart.getTime())),
      new Date(Math.max(visibleEnd.getTime(), monthEnd.getTime())),
    ];
  }

  function periodLabel() {
    const dateOptions = { month: "long", day: "numeric", year: "numeric" };
    if (state.view === "month") {
      return state.date.toLocaleDateString("en-PH", { month: "long", year: "numeric" });
    }
    if (state.view === "day") return state.date.toLocaleDateString("en-PH", dateOptions);
    const [start, end] = viewRange();
    if (start.getMonth() === end.getMonth()) {
      return `${start.toLocaleDateString("en-PH", { month: "long" })} ${start.getDate()}–${end.getDate()}, ${end.getFullYear()}`;
    }
    return `${start.toLocaleDateString("en-PH", { month: "short", day: "numeric" })} – ${end.toLocaleDateString("en-PH", dateOptions)}`;
  }

  function setView(view) {
    state.view = view;
    $$('[data-calendar-view]').forEach((button) => {
      button.setAttribute("aria-pressed", String(button.dataset.calendarView === view));
    });
    $("#calendar-weekdays").hidden = view === "day";
    loadCalendar();
  }

  function setCategoryOptions() {
    const filter = $("#calendar-category-filter");
    const activitySelect = form.elements.category_id;
    const oldFilterValue = filter.value;
    const oldActivityValue = activitySelect.value;
    const options = state.categories.map((category) =>
      `<option value="${Number(category.category_id)}">${esc(category.category_name)}</option>`,
    ).join("");
    filter.innerHTML = '<option value="">All categories</option>' + options;
    activitySelect.innerHTML = '<option value="">Choose a category</option>' + options;
    filter.value = state.categories.some((item) => String(item.category_id) === oldFilterValue) ? oldFilterValue : "";
    if (state.categories.some((item) => String(item.category_id) === oldActivityValue)) {
      activitySelect.value = oldActivityValue;
    }
  }

  function setupCalendarFilterDropdown(select) {
    const field = select.closest(".calendar-select-label");
    const label = field.querySelector("span");
    const menu = document.createElement("div");
    const trigger = document.createElement("button");
    const value = document.createElement("span");
    const arrow = document.createElement("span");
    let isOpen = false;
    let typeAhead = "";
    let typeAheadTimeout;

    label.id = `${select.id}-label`;
    value.id = `${select.id}-value`;
    value.className = "calendar-filter-trigger__value";
    arrow.className = "calendar-filter-trigger__arrow";
    arrow.setAttribute("aria-hidden", "true");
    trigger.type = "button";
    trigger.id = `${select.id}-trigger`;
    trigger.className = "calendar-filter-trigger";
    trigger.setAttribute("role", "combobox");
    trigger.setAttribute("aria-haspopup", "listbox");
    trigger.setAttribute("aria-expanded", "false");
    trigger.setAttribute("aria-controls", `${select.id}-options`);
    trigger.setAttribute("aria-labelledby", `${label.id} ${value.id}`);
    trigger.append(value, arrow);
    field.insertBefore(trigger, select);
    select.hidden = true;
    select.setAttribute("aria-hidden", "true");
    select.tabIndex = -1;

    menu.id = `${select.id}-options`;
    menu.className = "calendar-filter-menu";
    menu.setAttribute("role", "listbox");
    menu.setAttribute("aria-labelledby", label.id);
    menu.hidden = true;
    document.body.append(menu);

    function renderOptions() {
      menu.replaceChildren();
      Array.from(select.options).forEach((nativeOption) => {
        const option = document.createElement("button");
        option.type = "button";
        option.className = "calendar-filter-option";
        option.setAttribute("role", "option");
        option.setAttribute("aria-selected", String(nativeOption.value === select.value));
        option.tabIndex = -1;
        option.disabled = nativeOption.disabled;
        option.textContent = nativeOption.textContent.trim().replace(/\s+/g, " ");
        option.addEventListener("click", () => {
          select.value = nativeOption.value;
          select.dispatchEvent(new Event("change", { bubbles: true }));
          closeMenu(true);
        });
        menu.append(option);
      });

      const selectedOption = Array.from(select.options).find((option) => option.value === select.value);
      value.textContent = selectedOption ? selectedOption.textContent.trim().replace(/\s+/g, " ") : "";
    }

    function positionMenu() {
      if (!isOpen) return;
      let rect = trigger.getBoundingClientRect();
      let menuWidth = Math.min(Math.max(rect.width, 232), window.innerWidth - 16);
      menu.style.width = `${menuWidth}px`;
      menu.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - menuWidth - 8))}px`;
      const desiredHeight = Math.min(320, menu.scrollHeight);
      const availableBelow = window.innerHeight - rect.bottom - 12;
      const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
      const scrollAmount = Math.min(
        Math.max(0, desiredHeight - availableBelow),
        Math.max(0, maxScroll - window.scrollY),
      );
      if (scrollAmount > 0) window.scrollBy(0, scrollAmount);

      rect = trigger.getBoundingClientRect();
      menuWidth = Math.min(Math.max(rect.width, 232), window.innerWidth - 16);
      const available = window.innerHeight - rect.bottom - 12;
      menu.style.top = `${rect.bottom + 4}px`;
      menu.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - menuWidth - 8))}px`;
      menu.style.width = `${menuWidth}px`;
      menu.style.maxHeight = `${Math.max(48, Math.min(320, available))}px`;
    }

    function closeMenu(returnFocus) {
      isOpen = false;
      menu.hidden = true;
      trigger.setAttribute("aria-expanded", "false");
      if (returnFocus) trigger.focus();
    }

    function openMenu() {
      isOpen = true;
      menu.hidden = false;
      trigger.setAttribute("aria-expanded", "true");
      positionMenu();
      const selectedOption = menu.querySelector('[aria-selected="true"]:not(:disabled)');
      const firstOption = menu.querySelector('[role="option"]:not(:disabled)');
      (selectedOption || firstOption)?.focus();
    }

    trigger.addEventListener("click", () => {
      if (isOpen) closeMenu(false);
      else openMenu();
    });
    trigger.addEventListener("keydown", (event) => {
      if (["ArrowDown", "ArrowUp", "Enter", " "].includes(event.key)) {
        event.preventDefault();
        openMenu();
      }
    });
    menu.addEventListener("keydown", (event) => {
      const options = Array.from(menu.querySelectorAll('[role="option"]:not(:disabled)'));
      const currentIndex = options.indexOf(document.activeElement);
      if (event.key === "Escape") {
        event.preventDefault();
        closeMenu(true);
      } else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
        event.preventDefault();
        const direction = event.key === "ArrowDown" ? 1 : -1;
        const start = currentIndex < 0 ? 0 : currentIndex + direction;
        options[(start + options.length) % options.length]?.focus();
      } else if (event.key === "Home" || event.key === "End") {
        event.preventDefault();
        options[event.key === "Home" ? 0 : options.length - 1]?.focus();
      } else if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        document.activeElement.click();
      } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
        typeAhead += event.key.toLocaleLowerCase();
        window.clearTimeout(typeAheadTimeout);
        typeAheadTimeout = window.setTimeout(() => { typeAhead = ""; }, 700);
        const match = options.find((option) => option.textContent.toLocaleLowerCase().startsWith(typeAhead));
        match?.focus();
      }
    });

    document.addEventListener("pointerdown", (event) => {
      if (isOpen && !field.contains(event.target) && !menu.contains(event.target)) closeMenu(false);
    });
    document.addEventListener("focusin", (event) => {
      if (isOpen && !field.contains(event.target) && !menu.contains(event.target)) closeMenu(false);
    });
    window.addEventListener("scroll", positionMenu, { passive: true });
    window.addEventListener("resize", positionMenu);
    select.addEventListener("change", renderOptions);
    new MutationObserver(renderOptions).observe(select, { childList: true, subtree: true });
    renderOptions();
  }

  async function loadBookingOptions() {
    const { bookings } = await request("calendar/bookings.php");
    state.bookingOptions = bookings;
    const select = form.elements.booking_id;
    const selected = select.value;
    select.innerHTML = '<option value="">No related booking</option>' + bookings.map((booking) => {
      const label = `${eventTypeLabel(booking.event_type, booking.other_event_type)} · ${booking.event_date} · ${booking.status} · #${booking.booking_id}`;
      return `<option value="${Number(booking.booking_id)}">${esc(label)}</option>`;
    }).join("");
    if (bookings.some((booking) => String(booking.booking_id) === selected)) select.value = selected;
  }

  function matchesFilters(event) {
    const search = state.filter.search.trim().toLocaleLowerCase();
    if (state.filter.categoryId && event.categoryId !== state.filter.categoryId) return false;
    if (state.filter.status) {
      const separator = state.filter.status.indexOf(":");
      const expectedSource = separator > -1 ? state.filter.status.slice(0, separator) : "activity";
      const expectedStatus = separator > -1 ? state.filter.status.slice(separator + 1) : state.filter.status;
      if (event.status !== expectedStatus || event.source !== expectedSource) return false;
    }
    if (search) {
      const haystack = [event.title, event.description, event.categoryName, event.location, event.status, event.bookingId]
        .join(" ").toLocaleLowerCase();
      if (!haystack.includes(search)) return false;
    }
    return true;
  }

  function filteredEvents() {
    return state.events.filter(matchesFilters);
  }

  function statusClass(event) {
    if (event.source === "booking" || event.source === "appointment") {
      if (event.status === "pending") return "calendar-event--pending";
      if (["declined", "cancelled"].includes(event.status)) return "calendar-event--cancelled";
      if (event.status === "completed") return "calendar-event--completed";
      if (event.source === "appointment") return "calendar-event--appointment";
      return "calendar-event--booking";
    }
    return `calendar-event--${event.status}`;
  }

  function eventButton(event) {
    const time = event.source === "booking" ? "" : event.startTime;
    const label = `${event.title}${time ? `, ${time}` : ""}, ${event.status}`;
    return `<button class="calendar-event ${event.source === "booking" ? "calendar-event--booking" : ""} ${statusClass(event)}" type="button" data-event="${esc(event.key)}" aria-label="${esc(label)}">${time ? `<span class="calendar-event__time">${esc(time)}</span>` : ""}<span class="calendar-event__title">${esc(event.title)}</span></button>`;
  }

  function dateEvents(date, events = filteredEvents()) {
    const key = dayKey(date);
    return events.filter((event) => event.date === key).sort((a, b) => {
      const left = a.startTime || "00:00";
      const right = b.startTime || "00:00";
      return left.localeCompare(right) || a.title.localeCompare(b.title);
    });
  }

  function dayMarkup(date, options = {}) {
    const dateKey = dayKey(date);
    const outside = options.outside ? " calendar-day--outside" : "";
    const today = dateKey === toIsoDate(new Date()) ? " calendar-day--today" : "";
    const events = dateEvents(date);
    const visibleEvents = state.view === "month" ? events.slice(0, 3) : events;
    const weekday = date.toLocaleDateString("en-PH", { weekday: "short" });
    return `<article class="calendar-day${outside}${today}" data-day="${dateKey}"><div class="calendar-day__heading"><button class="calendar-day__number" type="button" data-open-day="${dateKey}" aria-label="Show ${esc(date.toLocaleDateString("en-PH", { dateStyle: "full" }))}">${date.getDate()}</button><span class="calendar-day__weekday">${esc(weekday)}</span></div><div class="calendar-day__events">${visibleEvents.length ? visibleEvents.map(eventButton).join("") : state.view === "day" ? '<div class="calendar-empty-day">No activities scheduled for this day.</div>' : ""}${events.length > visibleEvents.length ? `<button class="calendar-more" type="button" data-open-day="${dateKey}">+${events.length - visibleEvents.length} more</button>` : ""}</div></article>`;
  }

  function renderGrid() {
    const [start, end] = viewRange();
    $("#calendar-period").textContent = periodLabel();
    grid.className = `calendar-grid calendar-grid--${state.view}`;
    if (state.view === "day") {
      grid.innerHTML = dayMarkup(state.date);
      return;
    }
    const days = [];
    for (let cursor = new Date(start); cursor <= end; cursor = shiftDate(cursor, 1)) {
      days.push(new Date(cursor));
    }
    grid.innerHTML = days.map((date) => dayMarkup(date, {
      outside: state.view === "month" && date.getMonth() !== state.date.getMonth(),
    })).join("");
  }

  function renderSummary() {
    const month = state.date.getMonth();
    const year = state.date.getFullYear();
    const events = state.events.filter((event) => {
      const date = localDate(event.date);
      return date.getMonth() === month && date.getFullYear() === year;
    });
    $("#summary-scheduled").textContent = events.filter((event) => event.source === "activity" && event.status === "scheduled").length;
    $("#summary-approved").textContent = events.filter((event) => event.source === "booking" && event.status === "approved").length;
    $("#summary-completed").textContent = events.filter((event) => event.source === "activity" && event.status === "completed").length;
  }

  function upcomingEvents() {
    return state.upcoming.filter((event) => event.source === "booking"
      ? event.status === "approved"
      : event.source === "appointment"
        ? ["pending", "approved"].includes(event.status)
      : ["scheduled", "ongoing"].includes(event.status)).filter(matchesFilters).sort((a, b) => a.date.localeCompare(b.date)
      || (a.startTime || "00:00").localeCompare(b.startTime || "00:00")
      || a.title.localeCompare(b.title)).slice(0, 8);
  }

  function statusPill(event) {
    const status = event.source === "booking" ? `Booking ${event.status}` : event.source === "appointment" ? `Appointment ${event.status}` : event.status;
    return `<span class="calendar-status-pill calendar-status-pill--${esc(event.status)}">${esc(status)}</span>`;
  }

  function renderUpcoming() {
    const list = upcomingEvents();
    const box = $("#upcoming-activities");
    $("#upcoming-count").textContent = String(list.length);
    if (!list.length) {
      box.innerHTML = '<p class="calendar-upcoming-empty">Nothing scheduled in the next 30 days.</p>';
      return;
    }
    box.innerHTML = list.map((event) => {
      const date = localDate(event.date).toLocaleDateString("en-PH", { month: "short", day: "numeric" });
      const time = event.source === "booking" ? "Time not specified" : event.source === "appointment" ? event.startTime : `${event.startTime}–${event.endTime}`;
      const category = event.source === "booking" ? "Customer booking" : event.categoryName;
      return `<button class="calendar-upcoming-item" type="button" data-event="${esc(event.key)}"><span class="calendar-upcoming-item__top"><span class="calendar-upcoming-item__meta">${esc(date)} · ${esc(time)}</span>${statusPill(event)}</span><span class="calendar-upcoming-item__title">${esc(event.title)}</span><span class="calendar-upcoming-item__category">${esc(category)}</span></button>`;
    }).join("");
  }

  function addEventsToMap(events) {
    state.eventByKey.clear();
    events.forEach((event) => state.eventByKey.set(event.key, event));
  }

  async function loadCalendar() {
    const requestId = ++state.loadingId;
    const [from, to] = requestRange();
    $("#calendar-period").textContent = periodLabel();
    grid.innerHTML = '<div class="calendar-loading">Loading activities…</div>';
    try {
      const today = new Date();
      const params = new URLSearchParams({
        from: toIsoDate(from),
        to: toIsoDate(to),
        upcoming_from: toIsoDate(today),
        upcoming_to: toIsoDate(shiftDate(today, 30)),
      });
      const data = await request(`calendar/read.php?${params}`);
      if (requestId !== state.loadingId) return;
      state.categories = data.categories || [];
      setCategoryOptions();
      state.events = [
        ...(data.activities || []).map(normalizeActivity),
        ...(data.bookings || []).map(normalizeBooking),
        ...(data.appointments || []).map(normalizeAppointment),
      ];
      state.upcoming = [
        ...(data.upcoming_activities || []).map(normalizeActivity),
        ...(data.upcoming_bookings || []).map(normalizeBooking),
        ...(data.upcoming_appointments || []).map(normalizeAppointment),
      ];
      addEventsToMap([...state.events, ...state.upcoming]);
      renderGrid();
      renderSummary();
      renderUpcoming();
    } catch (error) {
      if (requestId !== state.loadingId) return;
      grid.innerHTML = `<div class="calendar-loading">${esc(error.message)}</div>`;
      $("#upcoming-activities").innerHTML = `<p class="calendar-upcoming-empty">${esc(error.message)}</p>`;
      showFeedback(error.message, "error");
    }
  }

  function openActivityForm(event = null) {
    form.reset();
    form.elements.activity_id.value = event?.source === "activity" ? event.id : "";
    form.elements.title.value = event?.source === "activity" ? event.title : "";
    form.elements.description.value = event?.source === "activity" ? event.description : "";
    form.elements.category_id.value = event?.source === "activity" ? event.categoryId : "";
    form.elements.status.value = event?.source === "activity" ? event.status : "scheduled";
    form.elements.activity_date.value = event?.source === "activity" ? event.date : toIsoDate(state.date);
    form.elements.start_time.value = event?.source === "activity" ? event.startTime : "09:00";
    form.elements.end_time.value = event?.source === "activity" ? event.endTime : "10:00";
    form.elements.location.value = event?.source === "activity" ? event.location : "";
    form.elements.booking_id.value = event?.source === "activity" ? String(event.bookingId || "") : "";
    $("#activity-dialog-title").textContent = event?.source === "activity" ? "Edit activity" : "Add activity";
    $("#save-activity").textContent = event?.source === "activity" ? "Save changes" : "Save activity";
    $("#activity-form-error").hidden = true;
    $("#activity-dialog").showModal();
    form.elements.title.focus();
  }

  function relatedBookingMarkup(booking) {
    if (!booking) return "";
    const eventType = eventTypeLabel(booking.event_type, booking.other_event_type);
    const date = booking.event_date ? localDate(booking.event_date).toLocaleDateString("en-PH", { dateStyle: "medium" }) : "—";
    return `<section class="calendar-detail__booking"><h3>Related booking #${Number(booking.booking_id)}</h3><p>${esc(eventType)} · ${esc(date)} · ${esc(booking.status || "")}</p><p>Location: ${esc(booking.event_location || "Not provided")}</p><a class="calendar-button calendar-button--quiet" href="Admin-bookings.html?booking=${Number(booking.booking_id)}">Open booking details</a></section>`;
  }

  function openDetails(event) {
    const dialog = $("#details-dialog");
    const details = $("#activity-details");
    const isBooking = event.source === "booking";
    const isAppointment = event.source === "appointment";
    const date = localDate(event.date).toLocaleDateString("en-PH", { dateStyle: "full" });
    const time = isBooking
      ? "Not recorded in the booking schedule"
      : isAppointment
        ? `${event.startTime} (end time not recorded)`
        : `${event.startTime}–${event.endTime}`;
    const status = isBooking ? `Booking ${event.status}` : isAppointment ? `Appointment ${event.status}` : event.status;
    const category = isBooking ? "Customer Event" : `${event.categoryGroup} · ${event.categoryName}`;
    const description = isBooking
      ? "This event is loaded from the existing booking record. Changes to its date, venue, or status are reflected when the calendar refreshes."
      : isAppointment
        ? "This consultation is loaded from the existing appointment record. Its status, date, and start time are reflected from Appointment Management."
        : (event.description || "No description provided.");
    const locationLabel = isAppointment ? "Meeting method" : "Location";
    const location = event.location || "Not provided";
    const action = isBooking
      ? `<a class="calendar-button calendar-button--primary" href="Admin-bookings.html?booking=${Number(event.bookingId)}">Open booking</a>`
      : isAppointment
        ? `<a class="calendar-button calendar-button--primary" href="Admin-appointments.html#appointment-${Number(event.appointmentId)}">Open appointment</a>`
        : `<button class="calendar-button calendar-button--quiet" type="button" data-edit-activity="${event.id}">Edit</button><button class="calendar-button calendar-button--danger" type="button" data-delete-activity="${event.id}">Delete</button>`;
    details.innerHTML = `<div class="calendar-detail__header"><div><p class="calendar-eyebrow">${esc(category)}</p><h2 class="calendar-detail__title" id="details-title">${esc(event.title)}</h2></div><button type="button" class="calendar-dialog__close" data-close-dialog="details-dialog" aria-label="Close">×</button></div><p class="calendar-detail__description">${esc(description)}</p><div class="calendar-detail__grid"><div class="calendar-detail__item"><span>Date</span><strong>${esc(date)}</strong></div><div class="calendar-detail__item"><span>${isBooking ? "Booking status" : isAppointment ? "Appointment status" : "Activity status"}</span><strong>${esc(status)}</strong></div><div class="calendar-detail__item"><span>${isBooking ? "Scheduled time" : "Time"}</span><strong>${esc(time)}</strong></div><div class="calendar-detail__item"><span>${esc(locationLabel)}</span><strong>${esc(location)}</strong></div>${!isBooking && !isAppointment ? `<div class="calendar-detail__item"><span>Created</span><strong>${esc(event.createdAt ? new Date(String(event.createdAt).replace(" ", "T")).toLocaleString("en-PH") : "—")}</strong></div>` : ""}</div>${relatedBookingMarkup(event.relatedBooking)}<div class="calendar-detail__actions">${action}</div>`;
    dialog.showModal();
  }

  function askConfirmation(title, message, confirmLabel = "Delete") {
    const dialog = $("#confirm-dialog");
    $("#confirm-title").textContent = title;
    $("#confirm-message").textContent = message;
    $("#confirm-accept").textContent = confirmLabel;
    dialog.showModal();
    return new Promise((resolve) => {
      resolveConfirmation = resolve;
    });
  }

  function closeDialog(id) {
    const dialog = document.getElementById(id);
    if (dialog?.open) dialog.close();
  }

  async function deleteActivity(activityId) {
    const confirmed = await askConfirmation(
      "Delete activity?",
      "This will permanently delete the calendar activity. Any related customer booking will remain unchanged.",
    );
    if (!confirmed) return;
    try {
      await request("calendar/delete.php", {
        method: "POST",
        body: JSON.stringify({ activity_id: activityId, _csrf_token: csrfToken }),
      });
      closeDialog("details-dialog");
      showFeedback("Activity deleted.");
      await loadCalendar();
    } catch (error) {
      const details = $("#activity-details");
      let errorBox = $(".calendar-detail__error", details);
      if (!errorBox) {
        errorBox = document.createElement("p");
        errorBox.className = "calendar-form-error calendar-detail__error";
        details.prepend(errorBox);
      }
      errorBox.textContent = error.message;
    }
  }

  function renderCategoryList() {
    const groups = ["Customer Events", "Event Preparation", "Business Activities", "Appointments"];
    $("#category-list").innerHTML = state.categories.length
      ? state.categories.map((category) => `<div class="calendar-category-row" data-category-row="${Number(category.category_id)}"><input aria-label="Category name" value="${esc(category.category_name)}" maxlength="100" /><select aria-label="Category group">${groups.map((group) => `<option value="${esc(group)}" ${group === category.category_group ? "selected" : ""}>${esc(group)}</option>`).join("")}</select><button class="calendar-button calendar-button--quiet" type="button" data-save-category="${Number(category.category_id)}">Save</button><button class="calendar-button calendar-category-row__delete" type="button" data-delete-category="${Number(category.category_id)}">Delete</button></div>`).join("")
      : '<p class="calendar-upcoming-empty">No categories are available.</p>';
  }

  async function openCategories() {
    $("#category-form").reset();
    $("#category-form-error").hidden = true;
    renderCategoryList();
    $("#categories-dialog").showModal();
    $("#category-form").elements.category_name.focus();
  }

  async function confirmDeleteCategory(categoryId) {
    const confirmed = await askConfirmation(
      "Delete category?",
      "Categories used by activities cannot be removed. Activities and bookings will not be deleted.",
    );
    if (!confirmed) return;
    try {
      await request("calendar/category-delete.php", {
        method: "POST",
        body: JSON.stringify({ category_id: categoryId, _csrf_token: csrfToken }),
      });
      const data = await request("calendar/categories.php");
      state.categories = data.categories;
      setCategoryOptions();
      renderCategoryList();
      showFeedback("Category deleted.");
      await loadCalendar();
    } catch (error) {
      const errorBox = $("#category-form-error");
      errorBox.textContent = error.message;
      errorBox.hidden = false;
    }
  }

  function updatePeriod(amount) {
    const next = new Date(state.date);
    if (state.view === "month") next.setMonth(next.getMonth() + amount, 1);
    else if (state.view === "week") next.setDate(next.getDate() + 7 * amount);
    else next.setDate(next.getDate() + amount);
    state.date = next;
    loadCalendar();
  }

  function setFocusedDay(dateString) {
    state.date = localDate(dateString);
    setView("day");
  }

  async function initialize() {
    if (!(await requireAdmin())) return;
    try {
      const categories = await request("calendar/categories.php");
      state.categories = categories.categories || [];
      setCategoryOptions();
      await loadBookingOptions();
      await loadCalendar();
    } catch (error) {
      grid.innerHTML = `<div class="calendar-loading">${esc(error.message)}</div>`;
      showFeedback(error.message, "error");
    }
  }

  setupCalendarFilterDropdown($("#calendar-category-filter"));
  setupCalendarFilterDropdown($("#calendar-status-filter"));

  $("#calendar-previous").addEventListener("click", () => updatePeriod(-1));
  $("#calendar-next").addEventListener("click", () => updatePeriod(1));
  $("#calendar-today").addEventListener("click", () => {
    state.date = new Date();
    loadCalendar();
  });
  $$('[data-calendar-view]').forEach((button) => button.addEventListener("click", () => setView(button.dataset.calendarView)));
  $("#calendar-search").addEventListener("input", (event) => {
    state.filter.search = event.target.value;
    renderGrid();
    renderUpcoming();
  });
  $("#calendar-category-filter").addEventListener("change", (event) => {
    state.filter.categoryId = event.target.value;
    renderGrid();
    renderUpcoming();
  });
  $("#calendar-status-filter").addEventListener("change", (event) => {
    state.filter.status = event.target.value;
    renderGrid();
    renderUpcoming();
  });
  $("#add-activity").addEventListener("click", () => openActivityForm());
  $("#manage-categories").addEventListener("click", openCategories);

  grid.addEventListener("click", (event) => {
    const dayButton = event.target.closest("[data-open-day]");
    if (dayButton) {
      setFocusedDay(dayButton.dataset.openDay);
      return;
    }
    const eventButtonTarget = event.target.closest("[data-event]");
    if (eventButtonTarget) {
      const item = state.eventByKey.get(eventButtonTarget.dataset.event);
      if (item) openDetails(item);
    }
  });

  $("#upcoming-activities").addEventListener("click", (event) => {
    const button = event.target.closest("[data-event]");
    const item = button ? state.eventByKey.get(button.dataset.event) : null;
    if (item) openDetails(item);
  });

  document.addEventListener("click", (event) => {
    const closeButton = event.target.closest("[data-close-dialog]");
    if (closeButton) closeDialog(closeButton.dataset.closeDialog);
    const editButton = event.target.closest("[data-edit-activity]");
    if (editButton) {
      const activity = state.eventByKey.get(`activity-${editButton.dataset.editActivity}`);
      closeDialog("details-dialog");
      if (activity) openActivityForm(activity);
    }
    const deleteButton = event.target.closest("[data-delete-activity]");
    if (deleteButton) deleteActivity(Number(deleteButton.dataset.deleteActivity));
    const categorySave = event.target.closest("[data-save-category]");
    if (categorySave) {
      const row = categorySave.closest("[data-category-row]");
      const inputs = row.querySelectorAll("input,select");
      const error = $("#category-form-error");
      error.hidden = true;
      categorySave.disabled = true;
      request("calendar/category-save.php", {
        method: "POST",
        body: JSON.stringify({
          category_id: Number(categorySave.dataset.saveCategory),
          category_name: inputs[0].value.trim(),
          category_group: inputs[1].value,
          _csrf_token: csrfToken,
        }),
      }).then(async () => {
        const data = await request("calendar/categories.php");
        state.categories = data.categories || [];
        setCategoryOptions();
        renderCategoryList();
        showFeedback("Category updated.");
        await loadCalendar();
      }).catch((saveError) => {
        error.textContent = saveError.message;
        error.hidden = false;
      }).finally(() => {
        categorySave.disabled = false;
      });
    }
    const categoryDelete = event.target.closest("[data-delete-category]");
    if (categoryDelete) confirmDeleteCategory(Number(categoryDelete.dataset.deleteCategory));
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const saveButton = $("#save-activity");
    const errorBox = $("#activity-form-error");
    errorBox.hidden = true;
    saveButton.disabled = true;
    const payload = Object.fromEntries(new FormData(form).entries());
    if (!payload.activity_id) delete payload.activity_id;
    if (!payload.booking_id) payload.booking_id = null;
    payload.category_id = Number(payload.category_id);
    try {
      const result = await request("calendar/save.php", {
        method: "POST",
        body: JSON.stringify({ ...payload, _csrf_token: csrfToken }),
      });
      closeDialog("activity-dialog");
      showFeedback(result.updated ? "Activity updated." : "Activity added.");
      await loadCalendar();
    } catch (error) {
      errorBox.textContent = error.message;
      errorBox.hidden = false;
    } finally {
      saveButton.disabled = false;
    }
  });

  $("#category-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const categoryForm = event.currentTarget;
    const errorBox = $("#category-form-error");
    errorBox.hidden = true;
    const submit = categoryForm.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      await request("calendar/category-save.php", {
        method: "POST",
        body: JSON.stringify({
          category_name: categoryForm.elements.category_name.value.trim(),
          category_group: categoryForm.elements.category_group.value,
          _csrf_token: csrfToken,
        }),
      });
      const data = await request("calendar/categories.php");
      state.categories = data.categories || [];
      setCategoryOptions();
      renderCategoryList();
      categoryForm.reset();
      showFeedback("Category added.");
      await loadCalendar();
    } catch (error) {
      errorBox.textContent = error.message;
      errorBox.hidden = false;
    } finally {
      submit.disabled = false;
    }
  });

  $("#confirm-cancel").addEventListener("click", () => $("#confirm-dialog").close("cancel"));
  $("#confirm-accept").addEventListener("click", () => $("#confirm-dialog").close("confirm"));
  $("#confirm-dialog").addEventListener("close", () => {
    resolveConfirmation?.($("#confirm-dialog").returnValue === "confirm");
    resolveConfirmation = null;
  });
  ["activity-dialog", "details-dialog", "categories-dialog"].forEach((id) => {
    document.getElementById(id).addEventListener("click", (event) => {
      if (event.target === event.currentTarget) event.currentTarget.close();
    });
  });

  initialize();
})();
