window.setupMembershipAnimations = function () {
  $(window)
    .off("scroll.membership")
    .on("scroll.membership", function () {
      var scrollPosition = $(this).scrollTop();

      if ($(".membership-section").length) {
        var sectionPosition = $(".membership-section").offset().top;

        if (scrollPosition > sectionPosition - 500) {
          $(".benefit").each(function (i) {
            setTimeout(
              function (element) {
                $(element).addClass("visible");
              },
              i * 200,
              this
            );
          });
        }
      }
    });

  $(".benefit").addClass("benefit-animation");
};

window.setupHeaderEyes = function () {
  if (typeof window._owlTeardown === "function") {
    window._owlTeardown();
  }

  var perch = document.querySelector(".owl-perch");
  var watcher = document.querySelector(".owl-watcher");
  if (!perch && !watcher) return;

  var CORNERS = ["corner-tl", "corner-tr", "corner-bl", "corner-br"];
  var SCROLL_THRESHOLD = 100;
  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var timers = [];
  var currentCorner = -1;
  var watcherVisible = false;
  var relocating = false;
  var dwellArmed = false;
  var lastPointer = { x: window.innerWidth / 2, y: window.innerHeight / 2 };

  function later(fn, ms) {
    var id = setTimeout(function () {
      timers = timers.filter(function (t) { return t !== id; });
      if (document.hidden) {
        later(fn, ms);
        return;
      }
      fn();
    }, ms);
    timers.push(id);
    return id;
  }

  function clearTimers() {
    timers.forEach(function (id) { clearTimeout(id); });
    timers = [];
  }

  function rand(min, max) {
    return min + Math.random() * (max - min);
  }

  function blink(owl) {
    if (!owl || reduceMotion) return;
    owl.classList.add("is-blinking");
    later(function () {
      owl.classList.remove("is-blinking");
    }, 90);
  }

  function scheduleBlink(owl) {
    if (!owl || reduceMotion) return;
    later(function () {
      blink(owl);
      scheduleBlink(owl);
    }, rand(2200, 6200));
  }

  function followPointer(e) {
    lastPointer.x = e.clientX;
    lastPointer.y = e.clientY;
    if (!watcherVisible || !watcher || reduceMotion) return;
    ["left", "right"].forEach(function (side) {
      var eye = watcher.querySelector(".owl-eye-" + side);
      var pupil = watcher.querySelector(".owl-pupil-" + side);
      if (!eye || !pupil) return;
      var rect = eye.getBoundingClientRect();
      var dx = e.clientX - (rect.left + rect.width / 2);
      var dy = e.clientY - (rect.top + rect.height / 2);
      var dist = Math.hypot(dx, dy) || 1;
      var max = Math.min(rect.width, rect.height) * 0.22;
      var travel = Math.min(max, dist / 14);
      pupil.style.transform = "translate(" + ((dx / dist) * travel) + "px, " + ((dy / dist) * travel) + "px)";
    });
  }

  function setCorner(index) {
    if (!watcher) return;
    CORNERS.forEach(function (name) { watcher.classList.remove(name); });
    watcher.classList.add(CORNERS[index]);
    currentCorner = index;
  }

  function nextCorner() {
    var choices = CORNERS.map(function (_, i) { return i; }).filter(function (i) {
      return i !== currentCorner;
    });
    return choices[Math.floor(Math.random() * choices.length)];
  }

  function scheduleRuffle() {
    if (!watcher || reduceMotion) return;
    later(function () {
      if (watcherVisible && !relocating) {
        watcher.classList.add("is-ruffling");
        later(function () {
          watcher.classList.remove("is-ruffling");
        }, 520);
      }
      scheduleRuffle();
    }, rand(8000, 15000));
  }

  function scheduleDwell() {
    if (!watcher || reduceMotion || dwellArmed) return;
    dwellArmed = true;
    later(function () {
      dwellArmed = false;
      if (watcherVisible) relocate();
    }, rand(20000, 45000));
  }

  function relocate() {
    if (!watcher || !watcherVisible || relocating) return;
    relocating = true;
    watcher.classList.add("is-vanishing");
    later(function () {
      if (!watcherVisible) {
        watcher.classList.remove("is-vanishing");
        relocating = false;
        return;
      }
      setCorner(nextCorner());
      watcher.classList.remove("is-vanishing");
      relocating = false;
      followPointer({ clientX: lastPointer.x, clientY: lastPointer.y });
      scheduleDwell();
    }, reduceMotion ? 280 : 560);
  }

  function showWatcher() {
    if (!watcher || watcherVisible) return;
    watcherVisible = true;
    if (currentCorner < 0) setCorner(nextCorner());
    watcher.classList.remove("is-vanishing");
    watcher.classList.add("is-visible");
    followPointer({ clientX: lastPointer.x, clientY: lastPointer.y });
    scheduleDwell();
  }

  function hideWatcher() {
    if (!watcher || !watcherVisible) return;
    watcherVisible = false;
    relocating = false;
    watcher.classList.remove("is-visible", "is-vanishing", "is-ruffling");
  }

  function onScroll() {
    if (window.scrollY >= SCROLL_THRESHOLD) showWatcher();
    else hideWatcher();
  }

  function onVisibility() {
    if (!document.hidden && watcherVisible) {
      followPointer({ clientX: lastPointer.x, clientY: lastPointer.y });
    }
  }

  window.addEventListener("scroll", onScroll, { passive: true });
  document.addEventListener("mousemove", followPointer);
  document.addEventListener("visibilitychange", onVisibility);

  scheduleBlink(perch);
  scheduleBlink(watcher);
  if (!reduceMotion) {
    scheduleRuffle();
  }
  onScroll();

  window._owlTeardown = function () {
    clearTimers();
    window.removeEventListener("scroll", onScroll);
    document.removeEventListener("mousemove", followPointer);
    document.removeEventListener("visibilitychange", onVisibility);
    if (perch) perch.classList.remove("is-blinking");
    if (watcher) {
      watcher.classList.remove("is-blinking", "is-ruffling", "is-vanishing");
      watcher.querySelectorAll(".owl-pupil-left, .owl-pupil-right").forEach(function (pupil) {
        pupil.style.transform = "";
      });
    }
    window._owlTeardown = null;
  };
};
