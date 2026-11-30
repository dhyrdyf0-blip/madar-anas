// Madar Tech Landing Page interactions
document.addEventListener('DOMContentLoaded', () => {
  // تحديث سنة حقوق النشر تلقائياً
  const yearElement = document.getElementById('year');
  if (yearElement) yearElement.textContent = new Date().getFullYear();

  const nav = document.getElementById('mainNav');
  const menuButton = document.querySelector('[aria-controls="mainNav"]');
  const mobile = window.matchMedia('(max-width: 991.98px)');
  const backdrop = document.querySelector('.nav-backdrop');

  function setMenuOpen(open) {
    nav.classList.toggle('is-open', open);
    backdrop.hidden = !open;
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.setAttribute('aria-label', open ? 'إغلاق القائمة' : 'فتح القائمة');
  }

  menuButton.addEventListener('click', () => {
    setMenuOpen(!nav.classList.contains('is-open'));
  });
  backdrop.addEventListener('click', () => {
    setMenuOpen(false);
    menuButton.focus({ preventScroll: true });
  });
  nav.addEventListener('click', (event) => {
    if (mobile.matches && event.target.closest('a')) {
      setMenuOpen(false);
      menuButton.focus({ preventScroll: true });
    }
  });
  menuButton.closest('nav').addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && nav.classList.contains('is-open')) {
      setMenuOpen(false);
      menuButton.focus();
    }
  });
  mobile.addEventListener('change', () => setMenuOpen(false));

  // إرسال بيانات النموذج إلى واتساب
  const form = document.getElementById('contactForm');
  const feedback = document.getElementById('formFeedback');
  let whatsappNumber = '';
  MadarData.readPublic().then(content => {
    whatsappNumber = content.settings.whatsapp;
    form.querySelector('[type="submit"]').disabled = false;
  }).catch(() => { feedback.textContent = 'تعذّر تحميل بيانات التواصل حاليًا.'; });
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;

    const formData = new FormData(form);
    const name = String(formData.get('name')).trim();
    const email = String(formData.get('email')).trim();
    const phone = String(formData.get('phone')).trim();
    const message = String(formData.get('message')).trim();

    const text = [
      'مرحباً مدار تك، لدي استفسار جديد:',
      `الاسم: ${name}`,
      `البريد الإلكتروني: ${email}`,
      `رقم الهاتف: ${phone}`,
      `الرسالة: ${message}`
    ].join('\n');

    if (!whatsappNumber) {
      feedback.textContent = 'الإرسال غير مفعّل حاليًا. يرجى التواصل عبر البريد الإلكتروني أو إنستغرام.';
      return;
    }

    const whatsappUrl = `https://wa.me/${whatsappNumber}?text=${encodeURIComponent(text)}`;
    window.open(whatsappUrl, '_blank', 'noopener,noreferrer');
    feedback.textContent = 'تم تجهيز رسالتك في واتساب. اضغط إرسال داخل واتساب لإتمام الإرسال.';
  });

  // Slider: التنقل بين الشرائح
  const track = document.getElementById('spotlightTrack');
  const progress = document.getElementById('sliderProgress');
  const slideCount = () => track.children.length;
  let activeSlide = 0;
  const renderSlide = () => {
    if (!slideCount()) return;
    track.style.transform = `translateX(${activeSlide * 100}%)`;
    Array.from(track.children).forEach((slide, index) => { slide.inert = index !== activeSlide; });
    if (progress) progress.style.width = `${((activeSlide + 1) / slideCount()) * 100}%`;
  };
  MadarData.readPublic().then(() => {
    document.querySelectorAll('.slider-controls button').forEach(button => {
      button.disabled = slideCount() < 2;
    });
    renderSlide();
  }).catch(() => {});
  document.getElementById('slideNext')?.addEventListener('click', () => {
    if (!slideCount()) return;
    activeSlide = (activeSlide + 1) % slideCount();
    renderSlide();
  });
  document.getElementById('slidePrev')?.addEventListener('click', () => {
    if (!slideCount()) return;
    activeSlide = (activeSlide - 1 + slideCount()) % slideCount();
    renderSlide();
  });

  // ظهور الأقسام تدريجياً عند التمرير
  const revealTargets = document.querySelectorAll('.section-kicker, .service-card, .value-item, .program-row, .why-panel, .contact-form');
  revealTargets.forEach((element) => element.classList.add('js-reveal'));
  if ('IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });
    revealTargets.forEach((element) => revealObserver.observe(element));
  } else {
    revealTargets.forEach((element) => element.classList.add('is-visible'));
  }
});
