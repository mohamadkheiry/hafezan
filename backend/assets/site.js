/* تشکل قرآنی حافظان صادق — جاوااسکریپت سبک سایت عمومی (بدون هیچ وابستگی خارجی) */
(function () {
  'use strict';

  // --- منوی موبایل ---
  var navToggle = document.querySelector('.nav-toggle');
  var mainNav = document.getElementById('main-nav');
  if (navToggle && mainNav) {
    navToggle.addEventListener('click', function () {
      var isOpen = mainNav.classList.toggle('is-open');
      navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
    // بستن منو با کلیک روی هر لینک
    mainNav.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () {
        mainNav.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
      });
    });
  }

  // --- سوییچر زبان ---
  var langSwitcher = document.querySelector('.lang-switcher');
  var langCurrent = langSwitcher ? langSwitcher.querySelector('.lang-current') : null;
  if (langSwitcher && langCurrent) {
    langCurrent.addEventListener('click', function (event) {
      event.stopPropagation();
      var isOpen = langSwitcher.classList.toggle('is-open');
      langCurrent.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
    document.addEventListener('click', function (event) {
      if (!langSwitcher.contains(event.target)) {
        langSwitcher.classList.remove('is-open');
        langCurrent.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        langSwitcher.classList.remove('is-open');
        langCurrent.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // --- انیمیشن ورود عناصر هنگام اسکرول ---
  var revealEls = document.querySelectorAll('.reveal');
  if (revealEls.length && 'IntersectionObserver' in window) {
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in-view');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });
    revealEls.forEach(function (el) { observer.observe(el); });
  } else {
    revealEls.forEach(function (el) { el.classList.add('in-view'); });
  }
})();
