(function () {
  'use strict';

  function normDigits(str) {
    return String(str || '')
      .replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
      .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); });
  }

  /* 1. Poster Language Switcher + Lightbox */
  var posterTabs = document.querySelectorAll('.shok-poster-tab');
  var posterImgs = document.querySelectorAll('.shok-poster-img');
  var lightbox   = document.getElementById('shokPosterLightbox');
  var lbImg      = document.getElementById('shokLightboxImg');

  posterTabs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = btn.getAttribute('data-poster-target');
      posterTabs.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      posterImgs.forEach(function (img) {
        var active = img.getAttribute('data-poster-img') === target;
        img.classList.toggle('is-active', active);
        if (active && lbImg) lbImg.src = img.src;
      });
    });
  });

  var posterFrame = document.querySelector('[data-shok-lightbox="open"]');
  if (posterFrame && lightbox && lbImg) {
    posterFrame.addEventListener('click', function () {
      var activeImg = document.querySelector('.shok-poster-img.is-active');
      if (activeImg) lbImg.src = activeImg.src;
      lightbox.classList.add('is-open');
      lightbox.setAttribute('aria-hidden', 'false');
    });
    lightbox.addEventListener('click', function (e) {
      if (e.target === lightbox || e.target.classList.contains('shok-lightbox-close')) {
        lightbox.classList.remove('is-open');
        lightbox.setAttribute('aria-hidden', 'true');
      }
    });
  }

  /* 2. Portal Tabs (Register / Check Status) */
  var ptabs   = document.querySelectorAll('.shok-ptab');
  var ppanels = document.querySelectorAll('.shok-ppanel');
  ptabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      var t = tab.getAttribute('data-ptab');
      ptabs.forEach(function (b) { b.classList.toggle('is-active', b === tab); });
      ppanels.forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-ppanel') === t); });
    });
  });

  /* 3. Tier Radio Cards Highlight */
  var tierOpts = document.querySelectorAll('.shok-ts-opt');
  tierOpts.forEach(function (opt) {
    var radio = opt.querySelector('input[type="radio"]');
    if (!radio) return;
    radio.addEventListener('change', function () {
      tierOpts.forEach(function (o) { o.classList.remove('is-selected'); });
      opt.classList.add('is-selected');
    });
  });

  /* 4. Live AJAX Registration Form */
  var regForm    = document.getElementById('shokRegForm');
  var regErr     = document.getElementById('shokRegError');
  var regBtn     = document.getElementById('shokRegBtn');
  var regReceipt = document.getElementById('shokRegReceipt');

  if (regForm && typeof ShokRaffle !== 'undefined') {
    var serialInput = document.getElementById('shokSerial');
    var mobileInput = document.getElementById('shokMobile');

    if (serialInput) {
      serialInput.addEventListener('input', function () {
        this.value = normDigits(this.value).toUpperCase().replace(/\s+/g, '');
      });
    }
    if (mobileInput) {
      mobileInput.addEventListener('input', function () {
        this.value = normDigits(this.value).replace(/[^0-9]/g, '').slice(0, 11);
      });
    }

    regForm.addEventListener('submit', function (e) {
      e.preventDefault();
      regErr.style.display = 'none';

      var serial   = normDigits(document.getElementById('shokSerial').value).trim().toUpperCase();
      var fullName = document.getElementById('shokFullName').value.trim();
      var mobile   = normDigits(document.getElementById('shokMobile').value).replace(/[^0-9]/g, '');
      var catEl    = regForm.querySelector('input[name="card_category"]:checked');
      var category = catEl ? catEl.value : '';
      var consent  = document.getElementById('shokConsent').checked;

      if (serial.length < 4) {
        regErr.textContent = 'لطفاً شماره سریال معتبر روی کارت قرعه‌کشی را وارد کنید.';
        regErr.style.display = 'block';
        return;
      }
      if (fullName.length < 3) {
        regErr.textContent = 'لطفاً نام و نام خانوادگی کامل خود را وارد کنید.';
        regErr.style.display = 'block';
        return;
      }
      if (!/^09\d{9}$/.test(mobile)) {
        regErr.textContent = 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود (مثال: 09123456789).';
        regErr.style.display = 'block';
        return;
      }
      if (!consent) {
        regErr.textContent = 'برای ثبت کارت باید شرایط شرکت در قرعه‌کشی را بپذیرید.';
        regErr.style.display = 'block';
        return;
      }

      regBtn.disabled = true;
      regBtn.querySelector('.shok-btn-text').style.display = 'none';
      regBtn.querySelector('.shok-btn-spinner').style.display = 'inline';

      var fd = new FormData();
      fd.append('action', 'shok_register_card');
      fd.append('nonce', ShokRaffle.nonce);
      fd.append('card_serial', serial);
      fd.append('full_name', fullName);
      fd.append('mobile', mobile);
      fd.append('card_category', category);
      fd.append('consent', consent ? '1' : '0');

      fetch(ShokRaffle.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          regBtn.disabled = false;
          regBtn.querySelector('.shok-btn-text').style.display = 'inline';
          regBtn.querySelector('.shok-btn-spinner').style.display = 'none';

          if (!res || !res.success) {
            regErr.textContent = (res && res.data && res.data.message) ? res.data.message : 'خطایی رخ داد. لطفاً دوباره تلاش کنید.';
            regErr.style.display = 'block';
            return;
          }

          var d = res.data;
          document.getElementById('shokReceiptMsg').textContent = d.message;
          document.getElementById('shokRecSerial').textContent  = d.card_serial;
          document.getElementById('shokRecCat').textContent     = 'کارت ' + d.category_fa;
          document.getElementById('shokRecName').textContent    = d.full_name;
          document.getElementById('shokRecMobile').textContent  = d.mobile;
          document.getElementById('shokRecDraw').textContent    = d.draw_date;
          document.getElementById('shokRecSms').textContent     = d.sms_status === 'sent' ? 'ارسال شد ✓' : (d.sms_status === 'logged_test' ? 'ثبت‌شده (حالت آزمایشی)' : 'در صف ارسال');

          regForm.style.display = 'none';
          regReceipt.style.display = 'block';
        })
        .catch(function () {
          regBtn.disabled = false;
          regBtn.querySelector('.shok-btn-text').style.display = 'inline';
          regBtn.querySelector('.shok-btn-spinner').style.display = 'none';
          regErr.textContent = 'خطا در ارتباط با سرور. لطفاً دوباره تلاش کنید.';
          regErr.style.display = 'block';
        });
    });

    var regAnother = document.getElementById('shokRegisterAnother');
    if (regAnother) {
      regAnother.addEventListener('click', function () {
        regForm.reset();
        regReceipt.style.display = 'none';
        regForm.style.display = 'block';
      });
    }
  }

  /* 5. Live AJAX Status Checker */
  var statusForm = document.getElementById('shokStatusForm');
  var statusErr  = document.getElementById('shokStatusError');
  var statusOut  = document.getElementById('shokStatusResults');
  var statusBtn  = document.getElementById('shokStatusBtn');

  if (statusForm && typeof ShokRaffle !== 'undefined') {
    statusForm.addEventListener('submit', function (e) {
      e.preventDefault();
      statusErr.style.display = 'none';
      statusOut.style.display = 'none';
      statusOut.innerHTML = '';

      var q = normDigits(document.getElementById('shokStatusQuery').value).trim();
      if (q.length < 4) {
        statusErr.textContent = 'لطفاً شماره سریال کارت یا شماره موبایل ۱۱ رقمی را وارد کنید.';
        statusErr.style.display = 'block';
        return;
      }

      statusBtn.disabled = true;
      var fd = new FormData();
      fd.append('action', 'shok_check_status');
      fd.append('nonce', ShokRaffle.nonce);
      fd.append('query', q);

      fetch(ShokRaffle.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          statusBtn.disabled = false;
          if (!res || !res.success || !res.data || !res.data.items) {
            statusErr.textContent = (res && res.data && res.data.message) ? res.data.message : 'کارتی یافت نشد.';
            statusErr.style.display = 'block';
            return;
          }
          res.data.items.forEach(function (it) {
            var card = document.createElement('div');
            card.className = 'shok-status-item';
            var badgeCls = it.status === 'winner' ? 'is-winner' : (it.status === 'invalid' ? 'is-invalid' : '');
            var prizeHtml = it.prize_awarded ? '<div style="margin-top:8px;font-weight:800;color:#92400E">🎁 جایزه: ' + escapeHtml(it.prize_awarded) + '</div>' : '';
            card.innerHTML =
              '<div class="shok-status-item-top">' +
                '<strong dir="ltr">' + escapeHtml(it.card_serial) + '</strong>' +
                '<span class="shok-status-badge ' + badgeCls + '">' + escapeHtml(it.status_fa) + '</span>' +
              '</div>' +
              '<div style="font-size:13.5px;color:#55483D">نام: <strong>' + escapeHtml(it.full_name) + '</strong> | نوع کارت: <strong>' + escapeHtml(it.category_fa) + '</strong> | موبایل: <span dir="ltr">' + escapeHtml(it.mobile_masked) + '</span></div>' +
              '<div style="font-size:12px;color:#7A6E63;margin-top:4px">تاریخ ثبت: <span dir="ltr">' + escapeHtml(it.created_at) + '</span></div>' +
              prizeHtml;
            statusOut.appendChild(card);
          });
          statusOut.style.display = 'flex';
        })
        .catch(function () {
          statusBtn.disabled = false;
          statusErr.textContent = 'خطا در ارتباط با سرور.';
          statusErr.style.display = 'block';
        });
    });
  }

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.textContent = String(str || '');
    return div.innerHTML;
  }
})();
