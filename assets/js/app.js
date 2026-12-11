/**
 * ClassMate - Client-Side UI, Responsive Navigation & Validation Helpers
 */
(function () {
  // 1. Mobile Sidebar Drawer & Backdrop
  var menuToggle = document.getElementById('menuToggle');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('sidebarBackdrop');
  var closeBtn = document.getElementById('sidebarClose');

  function openSidebar() {
    if (!sidebar || !backdrop) return;
    sidebar.classList.add('open');
    backdrop.classList.add('open');
    document.body.style.overflow = 'hidden';
  }

  function closeSidebar() {
    if (!sidebar || !backdrop) return;
    sidebar.classList.remove('open');
    backdrop.classList.remove('open');
    document.body.style.overflow = '';
  }

  if (menuToggle) {
    menuToggle.addEventListener('click', openSidebar);
  }
  if (closeBtn) {
    closeBtn.addEventListener('click', closeSidebar);
  }
  if (backdrop) {
    backdrop.addEventListener('click', closeSidebar);
  }
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      closeSidebar();
      closeConfirmModal();
    }
  });

  // 2. Confirmation Modal for Safe Destructive Actions
  var modalBackdrop = document.getElementById('confirmModal');
  var modalMessage = document.getElementById('confirmModalMessage');
  var modalCancel = document.getElementById('confirmModalCancel');
  var modalConfirm = document.getElementById('confirmModalProceed');
  var pendingForm = null;

  function openConfirmModal(message, form) {
    if (!modalBackdrop || !modalMessage || !modalConfirm) {
      if (window.confirm(message)) {
        form.submit();
      }
      return;
    }
    pendingForm = form;
    modalMessage.textContent = message;
    modalBackdrop.classList.add('open');
    modalConfirm.focus();
  }

  function closeConfirmModal() {
    if (modalBackdrop) {
      modalBackdrop.classList.remove('open');
    }
    pendingForm = null;
  }

  if (modalCancel) {
    modalCancel.addEventListener('click', closeConfirmModal);
  }
  if (modalBackdrop) {
    modalBackdrop.addEventListener('click', function (ev) {
      if (ev.target === modalBackdrop) {
        closeConfirmModal();
      }
    });
  }
  if (modalConfirm) {
    modalConfirm.addEventListener('click', function () {
      if (pendingForm) {
        var formToSubmit = pendingForm;
        pendingForm = null;
        modalBackdrop.classList.remove('open');
        formToSubmit.submit();
      }
    });
  }

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (form && form.hasAttribute('data-confirm')) {
      ev.preventDefault();
      var msg = form.getAttribute('data-confirm') || 'Are you sure you want to proceed with this action?';
      openConfirmModal(msg, form);
    }
  });

  // 3. Dependent Course -> Batch Filter (data-course-target)
  var courseSelectors = document.querySelectorAll('select[data-batch-target]');
  courseSelectors.forEach(function (courseEl) {
    var batchId = courseEl.getAttribute('data-batch-target');
    var batchEl = document.getElementById(batchId);
    if (!batchEl) return;

    function syncBatches() {
      var chosen = courseEl.value;
      var opts = batchEl.querySelectorAll('option[data-course]');
      opts.forEach(function (opt) {
        var courseMatch = !chosen || opt.getAttribute('data-course') === chosen;
        opt.hidden = !courseMatch;
        opt.disabled = !courseMatch;
        if (!courseMatch && opt.selected) {
          batchEl.value = '';
        }
      });
    }

    courseEl.addEventListener('change', syncBatches);
    syncBatches();
  });

  // 4. Client-side numeric validation highlight for Marks inputs
  var markInputs = document.querySelectorAll('input[data-max-marks]');
  markInputs.forEach(function (inp) {
    inp.addEventListener('input', function () {
      var maxVal = parseInt(inp.getAttribute('data-max-marks'), 10);
      var raw = inp.value.trim();
      if (raw === '') {
        inp.classList.remove('input-error');
        return;
      }
      var num = Number(raw);
      if (!Number.isInteger(num) || num < 0 || (!isNaN(maxVal) && num > maxVal)) {
        inp.classList.add('input-error');
      } else {
        inp.classList.remove('input-error');
      }
    });
  });

  // 5. Loading indicator on standard submit forms (prevents accidental double submission)
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form || form.hasAttribute('data-confirm') || (form.method && form.method.toLowerCase() === 'get')) {
      return;
    }
    var submitBtn = form.querySelector('button[type="submit"]:not([name])') || form.querySelector('button[type="submit"]');
    if (submitBtn && !submitBtn.disabled) {
      submitBtn.dataset.originalText = submitBtn.innerHTML;
      submitBtn.disabled = true;
      submitBtn.style.opacity = '0.78';
      setTimeout(function () {
        submitBtn.disabled = false;
        submitBtn.style.opacity = '';
      }, 4000);
    }
  });
})();


// Collapsible Sidebar Nav Groups
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.nav-group-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var group = btn.closest('.nav-group');
      if (group) {
        group.classList.toggle('open');
      }
    });
  });
});
