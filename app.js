const projectGrid = document.getElementById("project-grid");
const status = document.getElementById("project-status");
let activeFilter = "all";
let projects = [];

function safeHttpUrl(value) {
  if (!value) return "";
  try {
    const url = new URL(value);
    return url.protocol === "https:" || url.protocol === "http:" ? url.href : "";
  } catch {
    return "";
  }
}

function safeProjectImage(value) {
  const remoteImage = safeHttpUrl(value);
  if (remoteImage) return remoteImage;
  return /^uploads\/[a-f0-9]{32}\.(?:jpg|png|webp)$/.test(value || "") ? value : "";
}

function createIcon(path) {
  const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
  svg.setAttribute("viewBox", "0 0 24 24");
  svg.setAttribute("fill", "none");
  svg.setAttribute("stroke", "currentColor");
  svg.setAttribute("stroke-width", "1.8");
  svg.setAttribute("stroke-linecap", "round");
  svg.setAttribute("stroke-linejoin", "round");
  svg.setAttribute("aria-hidden", "true");
  const shape = document.createElementNS("http://www.w3.org/2000/svg", "path");
  shape.setAttribute("d", path);
  svg.append(shape);
  return svg;
}

const supportsTilt = window.matchMedia("(hover: hover) and (pointer: fine)").matches
  && !window.matchMedia("(prefers-reduced-motion: reduce)").matches;

function enableTilt(element, maxAngle, baseX = 0, baseY = 0) {
  if (!supportsTilt) return;

  const reset = () => {
    element.classList.remove("is-tilting");
    ["--tilt-x", "--tilt-y", "--light-x", "--light-y"].forEach((property) => element.style.removeProperty(property));
  };

  element.addEventListener("pointermove", (event) => {
    if (event.pointerType !== "mouse" && event.pointerType !== "pen") return;
    const bounds = element.getBoundingClientRect();
    const x = ((event.clientX - bounds.left) / bounds.width) * 2 - 1;
    const y = ((event.clientY - bounds.top) / bounds.height) * 2 - 1;
    element.style.setProperty("--tilt-x", `${(baseX - y * maxAngle).toFixed(2)}deg`);
    element.style.setProperty("--tilt-y", `${(baseY + x * maxAngle).toFixed(2)}deg`);
    element.style.setProperty("--light-x", `${((x + 1) * 50).toFixed(1)}%`);
    element.style.setProperty("--light-y", `${((y + 1) * 50).toFixed(1)}%`);
    element.classList.add("is-tilting");
  });
  element.addEventListener("pointerleave", reset);
  element.addEventListener("pointercancel", reset);
}

function renderProjects() {
  projectGrid.replaceChildren();
  const visibleProjects = projects.filter((project) => activeFilter === "all" || project.category === activeFilter || (activeFilter === "HTML" && Array.isArray(project.tags) && project.tags.includes("HTML")));
  if (!visibleProjects.length) {
    const empty = document.createElement("p");
    empty.className = "empty-note";
    empty.textContent = projects.length ? "Aucun projet dans cette catégorie pour le moment." : "Les projets seront présentés ici prochainement.";
    projectGrid.append(empty);
    return;
  }

  visibleProjects.forEach((project) => {
    const card = document.createElement("article");
    card.className = "project-card";
    const art = document.createElement("div");
    art.className = `project-art${project.category === "PHP" ? " project-art--php" : project.category === "HTML" ? " project-art--html" : ""}`;
    const windowArt = document.createElement("div");
    windowArt.className = "art-window";
    const dots = document.createElement("div");
    dots.className = "art-dots";
    for (let index = 0; index < 3; index += 1) dots.append(document.createElement("i"));
    windowArt.append(dots);
    for (let index = 0; index < 3; index += 1) {
      const line = document.createElement("div");
      line.className = "art-line";
      windowArt.append(line);
    }
    const pill = document.createElement("div");
    pill.className = "art-pill";
    windowArt.append(pill);
    art.append(windowArt);

    const imageUrl = safeProjectImage(project.image);
    if (imageUrl) {
      const image = document.createElement("img");
      image.className = "project-image";
      image.src = imageUrl;
      image.alt = "";
      image.loading = "lazy";
      image.addEventListener("error", () => image.remove(), { once: true });
      art.append(image);
    }

    const topline = document.createElement("div");
    topline.className = "project-topline";
    const label = document.createElement("span");
    label.className = "project-label";
    label.textContent = project.category || "Projet";
    topline.append(label);
    art.append(topline);

    const content = document.createElement("div");
    content.className = "project-content";
    const title = document.createElement("h3");
    title.className = "project-title";
    title.textContent = project.name;
    const description = document.createElement("p");
    description.className = "project-description";
    description.textContent = project.description;
    const bottom = document.createElement("div");
    bottom.className = "project-bottom";
    const tags = document.createElement("div");
    tags.className = "project-tags";
    (Array.isArray(project.tags) ? project.tags : [project.category]).filter(Boolean).slice(0, 4).forEach((tagText) => {
      const tag = document.createElement("span");
      tag.className = "tag";
      tag.textContent = tagText;
      tags.append(tag);
    });
    bottom.append(tags);
    const linkUrl = safeHttpUrl(project.url);
    if (linkUrl) {
      const link = document.createElement("a");
      link.className = "project-link";
      link.href = linkUrl;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.append(document.createTextNode("Voir le projet "));
      link.append(createIcon("M7 17 17 7M7 7h10v10"));
      bottom.append(link);
    }
    content.append(title, description, bottom);
    card.append(art, content);
    projectGrid.append(card);
    enableTilt(card, 14);
  });
}

document.querySelectorAll(".filter-button").forEach((button) => {
  button.addEventListener("click", () => {
    activeFilter = button.dataset.filter;
    document.querySelectorAll(".filter-button").forEach((filter) => filter.setAttribute("aria-pressed", String(filter === button)));
    renderProjects();
  });
});

const themeButton = document.getElementById("theme-toggle");
const themeIcon = document.getElementById("theme-icon");
function applyTheme(theme) {
  const light = theme === "light";
  document.body.classList.toggle("light-theme", light);
  themeButton.setAttribute("aria-label", light ? "Activer le thème sombre" : "Activer le thème clair");
  themeIcon.innerHTML = light
    ? '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/>'
    : '<path d="M20.2 15.1A8.4 8.4 0 0 1 8.9 3.8 8.5 8.5 0 1 0 20.2 15.1Z"/>';
}
let savedTheme = "dark";
try { savedTheme = localStorage.getItem("portfolio-developpement-theme") || "dark"; } catch { /* Le thème sombre reste disponible sans stockage. */ }
applyTheme(savedTheme);
themeButton.addEventListener("click", () => {
  const nextTheme = document.body.classList.contains("light-theme") ? "dark" : "light";
  applyTheme(nextTheme);
  try { localStorage.setItem("portfolio-developpement-theme", nextTheme); } catch { /* Le changement de thème reste actif pour cette visite. */ }
});

const menuToggle = document.getElementById("menu-toggle");
const navLinks = document.getElementById("navigation");
menuToggle.addEventListener("click", () => {
  const open = menuToggle.getAttribute("aria-expanded") !== "true";
  menuToggle.setAttribute("aria-expanded", String(open));
  menuToggle.setAttribute("aria-label", open ? "Fermer le menu" : "Ouvrir le menu");
  navLinks.classList.toggle("is-open", open);
});
navLinks.addEventListener("click", (event) => {
  if (event.target.closest("a")) {
    navLinks.classList.remove("is-open");
    menuToggle.setAttribute("aria-expanded", "false");
    menuToggle.setAttribute("aria-label", "Ouvrir le menu");
  }
});

document.getElementById("year").textContent = new Date().getFullYear();
enableTilt(document.querySelector(".visual-window"), 11, 2, -5);
document.querySelectorAll(".split-panel").forEach((panel) => enableTilt(panel, 4));
enableTilt(document.querySelector(".contact-card"), 5);

const introMenu = document.getElementById("intro-menu");
if (introMenu && typeof introMenu.showModal === "function") {
  const cinematic = introMenu.querySelector(".intro-cinematic");
  const transition = introMenu.querySelector(".intro-transition");
  const scenes = [...introMenu.querySelectorAll(".cinematic-scene")];
  const cinematicTimers = [];
  const cinematicDuration = 5200;
  const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  if (!reducedMotion) {
    let transitioning = false;
    let soundEnabled = true;
    let cinematicAudioContext = null;
    const soundToggle = document.getElementById("cinematic-sound");
    const getAudioContext = () => {
      const AudioContextClass = window.AudioContext || window.webkitAudioContext;
      if (!AudioContextClass) return null;
      try {
        cinematicAudioContext ||= new AudioContextClass();
        return cinematicAudioContext;
      } catch {
        return null;
      }
    };
    const unlockAudio = () => {
      if (!soundEnabled) return;
      const context = getAudioContext();
      if (context?.state === "suspended") context.resume().catch(() => {});
    };
    const playTransitionSound = () => {
      if (!soundEnabled) return;
      const context = getAudioContext();
      if (!context || context.state === "closed") return;
      const play = () => {
        if (!soundEnabled || context.state !== "running") return;
        const start = context.currentTime + 0.015;
        const tone = context.createOscillator();
        const toneGain = context.createGain();
        tone.type = "sine";
        tone.frequency.setValueAtTime(190, start);
        tone.frequency.exponentialRampToValueAtTime(430, start + 0.2);
        tone.frequency.exponentialRampToValueAtTime(245, start + 0.58);
        toneGain.gain.setValueAtTime(0.0001, start);
        toneGain.gain.exponentialRampToValueAtTime(0.16, start + 0.035);
        toneGain.gain.exponentialRampToValueAtTime(0.0001, start + 0.62);
        tone.connect(toneGain);
        toneGain.connect(context.destination);
        tone.start(start);
        tone.stop(start + 0.64);

        const noiseBuffer = context.createBuffer(1, Math.floor(context.sampleRate * 0.28), context.sampleRate);
        const noiseSamples = noiseBuffer.getChannelData(0);
        for (let index = 0; index < noiseSamples.length; index += 1) noiseSamples[index] = Math.random() * 2 - 1;
        const noise = context.createBufferSource();
        const filter = context.createBiquadFilter();
        const noiseGain = context.createGain();
        filter.type = "lowpass";
        filter.frequency.setValueAtTime(900, start);
        filter.frequency.exponentialRampToValueAtTime(240, start + 0.24);
        noiseGain.gain.setValueAtTime(0.0001, start);
        noiseGain.gain.exponentialRampToValueAtTime(0.075, start + 0.035);
        noiseGain.gain.exponentialRampToValueAtTime(0.0001, start + 0.28);
        noise.buffer = noiseBuffer;
        noise.connect(filter);
        filter.connect(noiseGain);
        noiseGain.connect(context.destination);
        noise.start(start);
        noise.stop(start + 0.3);
      };
      if (context.state === "running") play();
      else context.resume().then(play).catch(() => {});
    };
    introMenu.addEventListener("pointerdown", unlockAudio);
    soundToggle.addEventListener("click", () => {
      soundEnabled = !soundEnabled;
      soundToggle.setAttribute("aria-pressed", String(soundEnabled));
      soundToggle.setAttribute("aria-label", soundEnabled ? "Couper le son de l’introduction" : "Activer le son de l’introduction");
      soundToggle.textContent = soundEnabled ? "SON · ON" : "SON · OFF";
      if (soundEnabled) playTransitionSound();
    });
    const finishCinematic = () => {
      if (transitioning) return;
      transitioning = true;
      cinematicTimers.forEach(window.clearTimeout);
      introMenu.removeEventListener("keydown", advanceCinematic);
      cinematic.setAttribute("aria-hidden", "true");
      transition.querySelector("strong").textContent = "Antoine Chavany";
      introMenu.classList.add("is-transitioning");
      playTransitionSound();
      window.setTimeout(() => {
        if (introMenu.open) introMenu.close();
        document.body.classList.remove("is-intro-playing");
        const home = document.getElementById("accueil");
        home.setAttribute("tabindex", "-1");
        window.history.replaceState(null, "", "#accueil");
        home.focus({ preventScroll: true });
        home.scrollIntoView({ behavior: "auto", block: "start" });
      }, 760);
    };
    const revealScene = (activeIndex) => {
      scenes.forEach((scene, index) => {
        const active = index === activeIndex;
        scene.classList.toggle("is-active", active);
        scene.setAttribute("aria-hidden", String(!active));
      });
      introMenu.dataset.cinematicScene = String(activeIndex + 1);
    };
    const advanceCinematic = (event) => {
      if (event.key !== "Enter" && event.key !== " ") return;
      event.preventDefault();
      finishCinematic();
    };

    introMenu.classList.add("is-cinematic");
    document.body.classList.add("is-intro-playing");
    cinematic.removeAttribute("aria-hidden");
    introMenu.showModal();
    introMenu.addEventListener("keydown", advanceCinematic);
    introMenu.addEventListener("cancel", (event) => {
      event.preventDefault();
      finishCinematic();
    });
    cinematicTimers.push(window.setTimeout(() => revealScene(0), 250));
    cinematicTimers.push(window.setTimeout(() => revealScene(1), 1900));
    cinematicTimers.push(window.setTimeout(() => revealScene(2), 3550));
    cinematicTimers.push(window.setTimeout(finishCinematic, cinematicDuration));
    document.getElementById("cinematic-skip").addEventListener("click", finishCinematic);
  }
}

fetch("projects.php", { headers: { Accept: "application/json" } })
  .then((response) => {
    if (!response.ok) throw new Error("Le serveur de projets est indisponible.");
    return response.json();
  })
  .then((savedProjects) => {
    projects = Array.isArray(savedProjects) ? savedProjects : [];
    renderProjects();
  })
  .catch(() => {
    status.textContent = "Les projets seront disponibles lorsque le portfolio sera lancé sur un serveur PHP.";
    renderProjects();
  });