(() => {
  "use strict";

  const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
  const pageExitDuration = 220;

  const isModifiedClick = (event) =>
    event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;

  const isSameDocumentHash = (url) =>
    url.origin === window.location.origin &&
    url.pathname === window.location.pathname &&
    url.search === window.location.search &&
    Boolean(url.hash);

  const scrollToHash = (hash) => {
    const target = document.getElementById(decodeURIComponent(hash.slice(1)));
    if (!target) return false;

    target.scrollIntoView({
      behavior: reducedMotion.matches ? "auto" : "smooth",
      block: "start",
    });
    return true;
  };

  const startPageTransition = (url) => {
    if (reducedMotion.matches) {
      window.location.assign(url.href);
      return;
    }

    document.body.classList.add("is-page-leaving");
    window.setTimeout(() => window.location.assign(url.href), pageExitDuration);
  };

  const enableLinkTransitions = () => {
    document.addEventListener("click", (event) => {
      const link = event.target.closest("a[href]");
      if (
        !link ||
        event.defaultPrevented ||
        event.button !== 0 ||
        isModifiedClick(event)
      )
        return;
      if (link.target && link.target !== "_self") return;
      if (link.hasAttribute("download") || link.dataset.bsToggle) return;

      const href = link.getAttribute("href");
      if (
        !href ||
        href.startsWith("#") ||
        /^(mailto:|tel:|javascript:)/i.test(href)
      ) {
        if (href?.startsWith("#") && scrollToHash(href)) {
          event.preventDefault();
          window.history.pushState(null, "", href);
        }
        return;
      }

      let url;
      try {
        url = new URL(link.href, window.location.href);
      } catch {
        return;
      }

      if (url.origin !== window.location.origin) return;
      if (isSameDocumentHash(url)) {
        event.preventDefault();
        if (scrollToHash(url.hash))
          window.history.pushState(null, "", url.hash);
        return;
      }

      event.preventDefault();
      startPageTransition(url);
    });
  };

  const enableScrollReveals = () => {
    if (document.body.classList.contains("reservation-page")) return;
    if (document.body.classList.contains("home-page")) {
      enableHomeScrollAnimations();
      return;
    }
    if (reducedMotion.matches || !("IntersectionObserver" in window)) return;

    const candidates = [
      ...document.querySelectorAll(
        "main > *, .content > *, .auth-card > *, .reservation-layout > *",
      ),
    ].filter(
      (element, index, elements) =>
        !element.classList.contains("scroll-reveal") &&
        !element.hidden &&
        elements.indexOf(element) === index,
    );

    if (!candidates.length) return;

    document.body.classList.add("motion-enabled");
    candidates.forEach((element, index) => {
      element.classList.add("motion-reveal");
      element.style.setProperty(
        "--motion-delay",
        `${Math.min(index % 4, 3) * 70}ms`,
      );
    });

    const observer = new IntersectionObserver(
      (entries, activeObserver) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          entry.target.classList.add("is-motion-visible");
          activeObserver.unobserve(entry.target);
        });
      },
      { rootMargin: "0px 0px -8% 0px", threshold: 0.08 },
    );

    candidates.forEach((element) => observer.observe(element));
  };

  const enableHomeScrollAnimations = () => {
    if (reducedMotion.matches) return;

    const hero = document.querySelector(".home-page .home-hero");
    if (hero) {
      let parallaxFrame = 0;
      const updateParallax = () => {
        parallaxFrame = 0;
        if (reducedMotion.matches) {
          hero.style.setProperty("--home-parallax-offset", "0px");
          return;
        }

        const maxOffset = window.matchMedia("(max-width: 767.98px)").matches
          ? 0
          : 26;
        const offset = Math.min(window.scrollY * 0.13, maxOffset);
        hero.style.setProperty("--home-parallax-offset", `${-offset}px`);
      };
      const scheduleParallaxUpdate = () => {
        if (!parallaxFrame)
          parallaxFrame = window.requestAnimationFrame(updateParallax);
      };

      window.addEventListener("scroll", scheduleParallaxUpdate, {
        passive: true,
      });
      window.addEventListener("resize", scheduleParallaxUpdate);
      reducedMotion.addEventListener?.("change", scheduleParallaxUpdate);
      scheduleParallaxUpdate();
    }

    if (!("IntersectionObserver" in window)) return;

    const targets = [];
    const addTarget = (element, variant, delay = 0) => {
      if (!element) return;
      element.classList.add("home-reveal", `home-reveal--${variant}`);
      element.style.setProperty("--home-reveal-delay", `${delay}ms`);
      targets.push(element);
    };
    const addTargets = (elements, variant, delayStep = 0, maxDelay = 0) => {
      elements.forEach((element, index) =>
        addTarget(element, variant, Math.min(index * delayStep, maxDelay)),
      );
    };
    const addPackageTarget = (element, delay = 0) => {
      if (!element) return;
      element.classList.add("package-scale-reveal");
      element.style.setProperty("--package-reveal-delay", `${delay}ms`);
      targets.push(element);
    };
    const addPackageTargets = (elements, delayStep = 0) => {
      elements.forEach((element, index) =>
        addPackageTarget(element, index * delayStep),
      );
    };
    const decor = document
      .getElementById("decor-services")
      ?.closest("section");
    const catering = document
      .getElementById("catering-services")
      ?.closest("section");
    const contact = document.getElementById("contact-us");

    addTarget(hero?.querySelector("h1"), "fade");
    addTarget(hero?.querySelector(".hero-copy"), "up", 130);
    addTargets(hero?.querySelectorAll(".hero-actions .btn") ?? [], "up", 120);
    addTarget(hero?.querySelector(".hero-highlights"), "up", 380);

    addTarget(decor?.querySelector(".section-heading"), "left");
    addTarget(decor?.querySelector(".decor-image-card"), "right", 100);
    addTargets(
      decor?.querySelectorAll(".decor-option") ?? [],
      "up",
      70,
      420,
    );

    const cateringHeading = catering?.querySelector(".section-heading");
    addPackageTarget(cateringHeading);
    addPackageTarget(cateringHeading?.querySelector("p:last-child"), 80);
    addPackageTargets(catering?.querySelectorAll(".package-card") ?? [], 120);

    addTarget(contact, "scale");
    addTarget(contact?.querySelector("h2"), "up", 90);
    addTarget(contact?.querySelector("div > p:not(.eyebrow)"), "up", 170);
    addTarget(contact?.querySelector(".btn"), "up", 250);
    addTargets(
      contact?.querySelectorAll(".contact-details a") ?? [],
      "up",
      90,
      180,
    );

    if (!targets.length) return;

    const observer = new IntersectionObserver(
      (entries, activeObserver) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          entry.target.classList.add("is-home-visible");
          activeObserver.unobserve(entry.target);
        });
      },
      { rootMargin: "0px 0px -8% 0px", threshold: 0.08 },
    );

    targets.forEach((target) => observer.observe(target));
    document.body.classList.add("has-home-animations");
  };

  const initializeMotion = () => {
    if (!reducedMotion.matches) {
      requestAnimationFrame(() => document.body.classList.add("page-is-ready"));
      enableScrollReveals();
    }
    enableLinkTransitions();
  };

  window.addEventListener("pageshow", () =>
    document.body.classList.remove("is-page-leaving"),
  );
  initializeMotion();
})();
