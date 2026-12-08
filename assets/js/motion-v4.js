/* ==========================================================================
   AdPulse IMC — v4.0 Luxury Motion & WebGL Engine
   Strictly brand-locked (#E10600 Red, #2FCB7C Green, #0A0C0B Obsidian)
   Zero layout shifts · GPU-only transforms · Auto-pauses offscreen & on mobile
   ========================================================================== */
(function () {
  "use strict";
  var w = window, d = document;
  var reduced = w.matchMedia && w.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var finePointer = w.matchMedia && w.matchMedia("(hover: hover) and (pointer: fine)").matches;
  var qa = function (s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); };

  function init() {
    initHeroWebGL();
    initMagneticButtons();
    initFrostedCursor();
    initTiltGlassCards();
    initVelocityMarquee();
    initScrollChoreography();
  }

  /* --------------------------------------------------------------------------
     1. Real-Time Three.js WebGL Liquid Chrome / Glassmorphic Pulse Ring Backdrop
     -------------------------------------------------------------------------- */
  function initHeroWebGL() {
    if (reduced || !w.THREE || w.innerWidth < 900) return;
    var hero = d.querySelector(".hero--ring, .page-hero--ring");
    if (!hero || hero.querySelector(".v4-webgl")) return;

    var THREE = w.THREE;
    var canvas = d.createElement("canvas");
    canvas.className = "v4-webgl";
    canvas.setAttribute("aria-hidden", "true");
    hero.insertBefore(canvas, hero.firstChild);

    var renderer;
    try {
      renderer = new THREE.WebGLRenderer({
        canvas: canvas,
        alpha: true,
        antialias: true,
        powerPreference: "high-performance"
      });
    } catch (e) {
      canvas.remove();
      return;
    }

    var dpr = Math.min(w.devicePixelRatio || 1, 1.5);
    renderer.setPixelRatio(dpr);
    renderer.setClearColor(0x000000, 0);

    var scene = new THREE.Scene();
    var camera = new THREE.PerspectiveCamera(42, 1, 0.1, 100);
    camera.position.set(0, 0, 8.6);

    var group = new THREE.Group();
    // Position subtly behind the center-right axis so it frames both typography & 3D video ring
    group.position.set(0.35, -0.1, 0);
    scene.add(group);

    // Sculpted Liquid Chrome / Glassmorphic Pulse Torus-Knot
    var knotGeo = new THREE.TorusKnotGeometry(2.15, 0.24, 150, 24, 2, 3);
    var glassMat = new THREE.MeshPhysicalMaterial({
      color: 0x111715,
      emissive: 0x050a08,
      metalness: 0.92,
      roughness: 0.14,
      clearcoat: 1.0,
      clearcoatRoughness: 0.08,
      reflectivity: 1.0,
      transparent: true,
      opacity: 0.52
    });
    var knot = new THREE.Mesh(knotGeo, glassMat);
    group.add(knot);

    // Outer brand-green glowing orbital ring
    var ring1Geo = new THREE.TorusGeometry(3.25, 0.018, 16, 120);
    var ring1Mat = new THREE.MeshBasicMaterial({ color: 0x2FCB7C, transparent: true, opacity: 0.34 });
    var ring1 = new THREE.Mesh(ring1Geo, ring1Mat);
    ring1.rotation.x = Math.PI * 0.38;
    ring1.rotation.y = Math.PI * 0.15;
    group.add(ring1);

    // Inner brand-red pulse ring
    var ring2Geo = new THREE.TorusGeometry(2.68, 0.022, 16, 120);
    var ring2Mat = new THREE.MeshBasicMaterial({ color: 0xE10600, transparent: true, opacity: 0.42 });
    var ring2 = new THREE.Mesh(ring2Geo, ring2Mat);
    ring2.rotation.x = -Math.PI * 0.32;
    ring2.rotation.y = -Math.PI * 0.2;
    group.add(ring2);

    // Ambient micro light dust in brand Red, Green & White
    var pCount = 150;
    var pPos = new Float32Array(pCount * 3);
    var pCol = new Float32Array(pCount * 3);
    var cRed = new THREE.Color(0xE10600);
    var cGrn = new THREE.Color(0x2FCB7C);
    var cWht = new THREE.Color(0xFFFFFF);
    for (var i = 0; i < pCount; i++) {
      var r = 2.4 + Math.random() * 4.4;
      var th = Math.random() * Math.PI * 2;
      var ph = Math.acos(2 * Math.random() - 1);
      pPos[i * 3] = r * Math.sin(ph) * Math.cos(th);
      pPos[i * 3 + 1] = r * Math.sin(ph) * Math.sin(th) * 0.7;
      pPos[i * 3 + 2] = r * Math.cos(ph) * 0.6;
      var c = i % 3 === 0 ? cRed : (i % 3 === 1 ? cGrn : cWht);
      pCol[i * 3] = c.r; pCol[i * 3 + 1] = c.g; pCol[i * 3 + 2] = c.b;
    }
    var pGeo = new THREE.BufferGeometry();
    pGeo.setAttribute("position", new THREE.BufferAttribute(pPos, 3));
    pGeo.setAttribute("color", new THREE.BufferAttribute(pCol, 3));
    var pMat = new THREE.PointsMaterial({
      size: 0.045,
      vertexColors: true,
      transparent: true,
      opacity: 0.65,
      blending: THREE.AdditiveBlending,
      depthWrite: false
    });
    var pts = new THREE.Points(pGeo, pMat);
    group.add(pts);

    // Brand-locked Rim Lighting
    var amb = new THREE.AmbientLight(0xffffff, 0.55);
    scene.add(amb);
    var redLight = new THREE.PointLight(0xE10600, 4.2, 22);
    redLight.position.set(-4.5, 2.5, 4.5);
    scene.add(redLight);
    var greenLight = new THREE.PointLight(0x2FCB7C, 3.8, 22);
    greenLight.position.set(4.8, -2.6, 4.2);
    scene.add(greenLight);
    var keyLight = new THREE.DirectionalLight(0xffffff, 1.1);
    keyLight.position.set(0, 4, 6);
    scene.add(keyLight);

    var W = 1, H = 1;
    function resize() {
      W = hero.clientWidth || w.innerWidth;
      H = hero.clientHeight || w.innerHeight;
      camera.aspect = W / H;
      camera.updateProjectionMatrix();
      renderer.setSize(W, H, false);
    }
    resize();
    w.addEventListener("resize", resize);

    var mx = 0, my = 0, tx = 0, ty = 0, scrollRatio = 0;
    if (finePointer) {
      w.addEventListener("pointermove", function (e) {
        tx = (e.clientX / w.innerWidth - 0.5) * 2;
        ty = (e.clientY / w.innerHeight - 0.5) * 2;
      }, { passive: true });
    }
    w.addEventListener("scroll", function () {
      scrollRatio = Math.min(1, Math.max(0, (w.scrollY || 0) / Math.max(1, H)));
    }, { passive: true });

    var vis = true, raf = 0;
    if ("IntersectionObserver" in w) {
      new IntersectionObserver(function (en) {
        vis = en[0].isIntersecting;
        if (vis && !raf && !d.hidden) raf = requestAnimationFrame(render);
      }, { threshold: 0.02 }).observe(hero);
    }
    d.addEventListener("visibilitychange", function () {
      if (!d.hidden && vis && !raf) raf = requestAnimationFrame(render);
    });

    var t = 0;
    function render() {
      raf = 0;
      if (!vis || d.hidden) return;
      t += 0.006;
      mx += (tx - mx) * 0.05;
      my += (ty - my) * 0.05;

      knot.rotation.x = t * 0.42 + my * 0.35 + scrollRatio * 0.8;
      knot.rotation.y = t * 0.58 + mx * 0.45 + scrollRatio * 1.1;
      ring1.rotation.z = t * 0.28;
      ring2.rotation.z = -t * 0.36;
      pts.rotation.y = t * 0.14 + mx * 0.15;

      var s = 1 + Math.sin(t * 1.2) * 0.035 + scrollRatio * 0.16;
      group.scale.set(s, s, s);
      group.position.y = -0.1 - scrollRatio * 0.8;

      renderer.render(scene, camera);
      raf = requestAnimationFrame(render);
    }
    raf = requestAnimationFrame(render);
  }

  /* --------------------------------------------------------------------------
     2. True Magnetic Buttons (Desktop Fine Pointer)
     -------------------------------------------------------------------------- */
  function initMagneticButtons() {
    if (reduced || !finePointer) return;
    var els = qa(".btn, .hring__btn, .cf-btn, .socials a");
    els.forEach(function (el) {
      if (el._v4Mag) return;
      el._v4Mag = true;
      var strength = el.classList.contains("btn") ? 0.24 : 0.32;
      el.addEventListener("pointermove", function (e) {
        var r = el.getBoundingClientRect();
        var dx = Math.max(-12, Math.min(12, (e.clientX - (r.left + r.width / 2)) * strength));
        var dy = Math.max(-10, Math.min(10, (e.clientY - (r.top + r.height / 2)) * strength));
        if (w.gsap) {
          w.gsap.to(el, { x: dx, y: dy, duration: 0.32, ease: "power2.out", overwrite: "auto" });
        } else {
          el.style.transform = "translate3d(" + dx.toFixed(1) + "px," + dy.toFixed(1) + "px,0)";
        }
      });
      el.addEventListener("pointerleave", function () {
        if (w.gsap) {
          w.gsap.to(el, { x: 0, y: 0, duration: 0.65, ease: "elastic.out(1, 0.45)", overwrite: "auto" });
        } else {
          el.style.transform = "";
        }
      });
    });
  }

  /* --------------------------------------------------------------------------
     3. Frosted Glass Cursor Pill Upgrade
     -------------------------------------------------------------------------- */
  function initFrostedCursor() {
    if (reduced || !finePointer) return;
    var ring = d.querySelector(".cursor-ring");
    if (!ring) return;
    var labelSpan = ring.querySelector("span");
    qa("[data-video], .pf-card, .proj, .vcard, .case-deep__media, .svc-dash").forEach(function (el) {
      if (el._v4Cur) return;
      el._v4Cur = true;
      el.addEventListener("mouseenter", function () {
        ring.classList.add("is-glass");
        if (labelSpan && !el.dataset.cursor) {
          labelSpan.textContent = el.hasAttribute("data-video") ? "PLAY" : "VIEW";
          ring.classList.add("is-label");
        }
      });
      el.addEventListener("mouseleave", function () {
        ring.classList.remove("is-glass");
        if (!el.dataset.cursor) ring.classList.remove("is-label");
      });
    });
  }

  /* --------------------------------------------------------------------------
     4. 3D Perspective Tilt + Radial Spotlight Glow Borders (All Cards)
     -------------------------------------------------------------------------- */
  function initTiltGlassCards() {
    if (reduced || !finePointer) return;
    var cards = qa(".deliv-card, .domain-card, .svc-dash, .post, .case-deep, .step, .pstep");
    cards.forEach(function (card) {
      if (card._v4Tilt) return;
      card._v4Tilt = true;
      card.classList.add("v4-tilt");
      var maxDeg = card.classList.contains("case-deep") || card.classList.contains("svc-dash") ? 4.5 : 7.5;

      card.addEventListener("pointermove", function (e) {
        var r = card.getBoundingClientRect();
        var px = (e.clientX - r.left) / Math.max(1, r.width);
        var py = (e.clientY - r.top) / Math.max(1, r.height);
        var rx = ((0.5 - py) * maxDeg * 2).toFixed(2) + "deg";
        var ry = ((px - 0.5) * maxDeg * 2).toFixed(2) + "deg";
        card.style.setProperty("--v4-rx", rx);
        card.style.setProperty("--v4-ry", ry);
        card.style.setProperty("--v4-mx", (px * 100).toFixed(1) + "%");
        card.style.setProperty("--v4-my", (py * 100).toFixed(1) + "%");
      });
      card.addEventListener("pointerleave", function () {
        card.style.setProperty("--v4-rx", "0deg");
        card.style.setProperty("--v4-ry", "0deg");
      });
    });
  }

  /* --------------------------------------------------------------------------
     5. Scroll-Velocity Synced Client Logo Marquee
     -------------------------------------------------------------------------- */
  function initVelocityMarquee() {
    if (reduced) return;
    var tracks = qa(".brands__track, .marquee__track");
    if (!tracks.length || !tracks[0].getAnimations) return;

    var lastY = w.scrollY || 0;
    var vel = 0;
    var ticking = false;

    function updateRate() {
      vel *= 0.88;
      var rate = Math.min(3.2, 1 + Math.abs(vel) * 0.045);
      tracks.forEach(function (tr) {
        var anims = tr.getAnimations();
        for (var i = 0; i < anims.length; i++) {
          if (anims[i].playState === "running") {
            anims[i].playbackRate = rate;
          }
        }
      });
      if (Math.abs(vel) > 0.35) {
        requestAnimationFrame(updateRate);
      } else {
        ticking = false;
        tracks.forEach(function (tr) {
          var anims = tr.getAnimations();
          for (var i = 0; i < anims.length; i++) anims[i].playbackRate = 1;
        });
      }
    }

    w.addEventListener("scroll", function () {
      var y = w.scrollY || 0;
      vel = Math.max(-55, Math.min(55, y - lastY));
      lastY = y;
      if (!ticking && Math.abs(vel) > 0.5) {
        ticking = true;
        requestAnimationFrame(updateRate);
      }
    }, { passive: true });
  }

  /* --------------------------------------------------------------------------
     6. Scroll-Scrubbed Showreel Scale-Up & Oversized Footer Watermark Reveal
     -------------------------------------------------------------------------- */
  function initScrollChoreography() {
    if (reduced || !w.gsap || !w.ScrollTrigger) return;
    var gsap = w.gsap;

    // Showreel Theater scale-up (0.92 -> 1.0)
    var cf = d.querySelector(".reels .coverflow");
    if (cf) {
      gsap.fromTo(cf,
        { scale: 0.91, opacity: 0.72, y: 28 },
        {
          scale: 1, opacity: 1, y: 0, ease: "none",
          scrollTrigger: { trigger: cf, start: "top 92%", end: "center 62%", scrub: 0.8 }
        }
      );
    }

    // Portfolio Case Studies subtle depth scale-in
    qa(".case-deep").forEach(function (cs) {
      gsap.fromTo(cs,
        { scale: 0.95, y: 36, opacity: 0 },
        {
          scale: 1, y: 0, opacity: 1, duration: 0.85, ease: "power3.out",
          scrollTrigger: { trigger: cs, start: "top 88%", once: true }
        }
      );
    });

    // Edge-to-Edge Oversized ADPULSE Footer Watermark Reveal
    var giant = d.querySelector(".footer__giant");
    if (giant) {
      gsap.fromTo(giant,
        { y: 44, opacity: 0.35, backgroundSize: "0% 100%" },
        {
          y: 0, opacity: 1, backgroundSize: "100% 100%", ease: "none",
          scrollTrigger: { trigger: giant, start: "top 96%", end: "bottom 84%", scrub: 0.7 }
        }
      );
    }
  }

  if (d.readyState === "loading") {
    d.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
