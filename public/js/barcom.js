/**
 * BARCOM — progressive enhancement only.
 * Every screen works without this file; it just makes a few of them nicer.
 */
/* The reader's language (EN | TG), for the few messages written here rather
   than in the page itself. bL(tagalog, english). */
var barcomEN = (document.querySelector('meta[name="barcom-lang"]') || {}).content === 'en';
function bL(tl, en) { return barcomEN ? en : tl; }

(function () {
  'use strict';

  /* ── Complaint wizard ──────────────────────────────────────────────────
     Five steps in one form, stepped here rather than on the server: a file
     input cannot be repopulated from markup, so a round-trip per step would
     silently drop whatever the resident already attached. */
  var wizard = document.getElementById('complaint-wizard');
  if (wizard) {
    var TITLES = [bL('Ilarawan ang inyong reklamo', 'Describe your complaint'), bL('Detalye ng insidente', 'Details of the incident'), bL('Ebidensya', 'Evidence'),
                  bL('Inyong contact info', 'Your contact info'), bL('Suriin bago isumite', 'Review before submitting')];
    var MAX_BYTES = 8 * 1024 * 1024;
    var step  = 1;
    var files = [];                     // the evidence list we control

    var sections = wizard.querySelectorAll('[data-step]');
    var store    = wizard.querySelector('[data-evidence-store]');
    var list     = wizard.querySelector('[data-evidence-list]');
    var errBox   = wizard.querySelector('[data-evidence-error]');

    function render() {
      sections.forEach(function (s) { s.hidden = Number(s.dataset.step) !== step; });
      wizard.querySelector('[data-step-number]').textContent = step;
      wizard.querySelector('[data-step-title]').textContent  = TITLES[step - 1];

      wizard.querySelectorAll('[data-rail]').forEach(function (r) {
        var n = Number(r.dataset.rail);
        r.querySelector('[data-rail-bar]').style.background =
          n <= step ? 'var(--color-accent)' : 'var(--color-divider)';
        r.querySelector('[data-rail-label]').style.color =
          n === step ? 'var(--color-accent-700)'
                     : 'color-mix(in srgb, var(--color-text) 55%, transparent)';
      });

      wizard.querySelector('[data-wizard-prev]').hidden   = step === 1;
      wizard.querySelector('[data-wizard-next]').hidden   = step === 5;
      wizard.querySelector('[data-wizard-submit]').hidden = step !== 5;

      if (step === 5) fillReview();
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /* Only validate the step being left, so a later required field does not
       block progress through an earlier one. */
    function stepIsValid() {
      var current = wizard.querySelector('[data-step="' + step + '"]');
      var fields  = current.querySelectorAll('input, select, textarea');
      for (var i = 0; i < fields.length; i++) {
        if (fields[i].offsetParent !== null && !fields[i].checkValidity()) {
          fields[i].reportValidity();
          return false;
        }
      }
      if (step === 1) {
        var n = document.getElementById('narration');
        if (n.value.trim().length < 20) {
          n.setCustomValidity(bL('Pakidagdagan po ang detalye ng inyong salaysay.', 'Please add more detail to your narration.'));
          n.reportValidity();
          n.setCustomValidity('');
          return false;
        }
      }
      return true;
    }

    wizard.querySelector('[data-wizard-next]').addEventListener('click', function () {
      if (!stepIsValid()) return;
      if (step < 5) { step++; render(); }
    });
    wizard.querySelector('[data-wizard-prev]').addEventListener('click', function () {
      if (step > 1) { step--; render(); }
    });

    /* ── Evidence: add, list, remove ──────────────────────────────────────
       Files live in our own array and are copied into the real input through
       a DataTransfer. That is what makes removal work: a FileList is
       read-only, so the only way to drop one is to rebuild the list. */
    function syncStore() {
      var dt = new DataTransfer();
      files.forEach(function (f) { dt.items.add(f); });
      store.files = dt.files;
    }

    function showError(msg) {
      errBox.textContent = msg;
      errBox.hidden = !msg;
    }

    function renderFiles() {
      list.innerHTML = '';
      list.hidden = files.length === 0;

      files.forEach(function (f, i) {
        var cell = document.createElement('div');
        cell.style.cssText = 'position:relative;border:1px solid var(--color-divider);' +
          'background:var(--color-surface);aspect-ratio:4 / 3;display:grid;place-items:center;overflow:hidden';

        if (f.type.indexOf('image/') === 0) {
          var img = document.createElement('img');
          img.src = URL.createObjectURL(f);
          img.alt = f.name;
          img.style.cssText = 'width:100%;height:100%;object-fit:cover;filter:grayscale(1)';
          // Release the object URL once drawn, so a long session does not leak.
          img.onload = function () { URL.revokeObjectURL(img.src); };
          cell.appendChild(img);
        } else {
          var tag = document.createElement('span');
          tag.textContent = 'PDF';
          tag.style.cssText = 'font-family:ui-monospace,monospace;font-size:11px;' +
            'background:var(--color-bg);padding:4px 7px';
          cell.appendChild(tag);
        }

        var name = document.createElement('span');
        name.textContent = f.name;
        name.title = f.name;
        name.style.cssText = 'position:absolute;left:0;right:0;bottom:0;background:var(--color-bg);' +
          'font-family:ui-monospace,monospace;font-size:10px;padding:4px 6px;' +
          'white-space:nowrap;overflow:hidden;text-overflow:ellipsis';
        cell.appendChild(name);

        var rm = document.createElement('button');
        rm.type = 'button';
        rm.textContent = '×';
        rm.title = bL('Alisin ang ', 'Remove ') + f.name;
        rm.setAttribute('aria-label', bL('Alisin ang ', 'Remove ') + f.name);
        rm.style.cssText = 'position:absolute;top:0;right:0;width:32px;height:32px;border:0;' +
          'cursor:pointer;background:var(--color-accent);color:var(--color-bg);' +
          'font-size:18px;line-height:1;font-family:inherit';
        rm.addEventListener('click', function () {
          files.splice(i, 1);
          syncStore();
          renderFiles();
          showError('');
        });
        cell.appendChild(rm);

        list.appendChild(cell);
      });
    }

    wizard.querySelectorAll('[data-evidence-input]').forEach(function (input) {
      input.addEventListener('change', function () {
        var rejected = [];
        Array.prototype.forEach.call(input.files, function (f) {
          if (f.size > MAX_BYTES) { rejected.push(f.name + ' (masyadong malaki)'); return; }
          // Skip a file already on the list, so picking twice is harmless.
          var dup = files.some(function (x) {
            return x.name === f.name && x.size === f.size && x.lastModified === f.lastModified;
          });
          if (!dup) files.push(f);
        });
        input.value = '';                  // let the same file be re-picked later
        syncStore();
        renderFiles();
        showError(rejected.length ? bL('Hindi naisama: ', 'Not included: ') + rejected.join(', ') + bL('. Hanggang 8 MB kada file.', '. Up to 8 MB per file.') : '');
      });
    });

    /* ── Camera capture ────────────────────────────────────────────────────
       Take a photo opens a viewfinder in the page and adds the shot to the
       same evidence list as an upload, so removal works identically.

       The file input behind the tile stays as the fallback. If getUserMedia
       is missing (an http:// origin, an old browser) or permission is
       refused, that input is clicked instead — a phone then offers its own
       camera, which is better than a dead button. */
    var camModal  = wizard.querySelector('[data-camera-modal]');
    var camTile   = wizard.querySelector('[data-camera-tile]');
    var camVideo  = wizard.querySelector('[data-camera-video]');
    var camShoot  = wizard.querySelector('[data-camera-shoot]');
    var camStatus = wizard.querySelector('[data-camera-status]');
    var camFallbackInput = wizard.querySelector('[data-camera-fallback]');
    var camStream = null;

    function cameraSupported() {
      return !!(window.navigator.mediaDevices && window.navigator.mediaDevices.getUserMedia);
    }

    function stopCamera() {
      if (camStream) {
        camStream.getTracks().forEach(function (t) { t.stop(); });
        camStream = null;
      }
      if (camVideo) camVideo.srcObject = null;
    }

    function closeCamera() {
      stopCamera();
      if (camModal) camModal.hidden = true;
      document.body.style.overflow = '';
    }

    function openCamera() {
      if (!camModal) return;
      camModal.hidden = false;
      document.body.style.overflow = 'hidden';
      camShoot.disabled = true;
      camStatus.textContent = bL('Hinihintay ang pahintulot sa camera…', 'Waiting for camera permission…');

      // facingMode is a preference, not a demand: a laptop has only one camera
      // and an exact constraint would fail outright there.
      window.navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'environment' }, audio: false
      }).then(function (stream) {
        camStream = stream;
        camVideo.srcObject = stream;
        camShoot.disabled = false;
        camStatus.textContent = bL('Itutok sa ebidensya, pagkatapos pindutin ang Kunan.', 'Point it at the evidence, then press Capture.');
      }).catch(function () {
        closeCamera();
        // Permission refused or no camera: hand it to the device.
        camStatus.textContent = '';
        if (camFallbackInput) camFallbackInput.click();
      });
    }

    if (camTile && camModal) {
      camTile.addEventListener('click', function (e) {
        if (!cameraSupported()) return;      // let the input handle it
        e.preventDefault();                  // the label would open the picker
        openCamera();
      });

      wizard.querySelectorAll('[data-camera-cancel]').forEach(function (b) {
        b.addEventListener('click', closeCamera);
      });
      camModal.addEventListener('click', function (e) {
        if (e.target === camModal) closeCamera();
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !camModal.hidden) closeCamera();
      });

      camShoot.addEventListener('click', function () {
        if (!camStream) return;
        var w = camVideo.videoWidth, h = camVideo.videoHeight;
        if (!w || !h) return;

        var canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        canvas.getContext('2d').drawImage(camVideo, 0, 0, w, h);

        canvas.toBlob(function (blob) {
          if (!blob) { closeCamera(); return; }
          var stamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19);
          var file = new File([blob], 'camera-' + stamp + '.jpg', { type: 'image/jpeg' });

          if (file.size > MAX_BYTES) {
            showError(bL('Masyadong malaki ang larawan. Subukan muli.', 'The photo is too large. Try again.'));
          } else {
            files.push(file);
            syncStore();
            renderFiles();
            showError('');
          }
          closeCamera();
        }, 'image/jpeg', 0.85);
      });
    }

    /* Anonymous notice mirrors the checkbox. */
    var anon = wizard.querySelector('[data-anon-toggle]');
    var anonNote = wizard.querySelector('[data-anon-note]');
    if (anon && anonNote) {
      anon.addEventListener('change', function () { anonNote.hidden = !anon.checked; });
    }

    /* The review step reads the form rather than tracking state separately,
       so it cannot drift from what will actually be submitted. */
    function fillReview() {
      function val(id) { return (document.getElementById(id) || {}).value || ''; }
      function put(sel, text) {
        var el = wizard.querySelector(sel);
        if (el) el.textContent = text;
      }

      var cat = wizard.querySelector('[data-cat-name]');
      put('[data-review-category]',
          cat && cat.textContent.trim() ? cat.textContent.trim() : bL('Itatakda ng barangay staff', 'To be set by barangay staff'));

      put('[data-review-narration]', val('narration').trim() || '—');

      var sel = document.getElementById('barangay_id');
      put('[data-review-barangay]', sel ? sel.options[sel.selectedIndex].text : '—');

      var d = val('incident_date'), t = val('incident_time');
      put('[data-review-when]', (d || t) ? ((d || '—') + (t ? ' · ' + t : '')) : bL('Hindi nakasaad', 'Not specified'));

      put('[data-review-location]',   val('incident_location').trim() || '—');
      put('[data-review-respondent]', val('respondent_name').trim() || bL('Walang ibinigay', 'None given'));
      put('[data-review-evidence]',
          files.length ? files.length + (files.length === 1 ? ' file attached' : ' files attached')
                       : bL('Walang nakalakip', 'None attached'));

      if (anon && anon.checked) put('[data-review-filedas]', 'Anonymous Complainant');
    }

    /* A required field inside a display:none step cannot be focused, so the
       browser refuses the submit and reports nothing the resident can see.
       Catch that here: find the offending field, jump to its step, and show
       the message where the field actually is. */
    wizard.addEventListener('submit', function (e) {
      var fields = wizard.querySelectorAll('input, select, textarea');
      for (var i = 0; i < fields.length; i++) {
        if (fields[i].checkValidity()) continue;

        e.preventDefault();
        var section = fields[i].closest('[data-step]');
        if (section) {
          step = Number(section.dataset.step);
          render();
        }
        fields[i].reportValidity();
        return;
      }
    });

    /* ── Draft, so a trip to Settings does not lose the complaint ──────────
       "Edit in Settings" leaves the page, and a wizard held only in memory
       would be gone on return. The text fields are kept in sessionStorage —
       which lasts for the tab and no longer — and restored on the way back.
       Files cannot be carried this way and are not; the resident re-picks them. */
    var DRAFT = 'barcom.complaint.draft';
    var draftFields = ['narration','incident_date','incident_time',
                       'incident_location','respondent_name','barangay_id'];

    function saveDraft() {
      try {
        var d = { step: step };
        draftFields.forEach(function (id) {
          var el = document.getElementById(id);
          if (el) d[id] = el.value;
        });
        var anonEl = wizard.querySelector('[data-anon-toggle]');
        if (anonEl) d.anon = anonEl.checked;
        window.sessionStorage.setItem(DRAFT, JSON.stringify(d));
      } catch (e) { /* private mode or full storage — the draft is a courtesy */ }
    }

    function restoreDraft() {
      var raw;
      try { raw = window.sessionStorage.getItem(DRAFT); } catch (e) { return; }
      if (!raw) return;
      try {
        var d = JSON.parse(raw);
        draftFields.forEach(function (id) {
          var el = document.getElementById(id);
          if (el && typeof d[id] === 'string' && d[id] !== '') el.value = d[id];
        });
        var anonEl = wizard.querySelector('[data-anon-toggle]');
        if (anonEl && d.anon) {
          anonEl.checked = true;
          anonEl.dispatchEvent(new window.Event('change'));
        }
        if (d.step >= 1 && d.step <= 5) step = d.step;
      } catch (e) { /* a corrupt draft is simply ignored */ }
      try { window.sessionStorage.removeItem(DRAFT); } catch (e) {}
    }

    wizard.querySelectorAll('[data-leave-to-settings]').forEach(function (a) {
      a.addEventListener('click', saveDraft);
    });
    wizard.addEventListener('submit', function () {
      try { window.sessionStorage.removeItem(DRAFT); } catch (e) {}
    });

    restoreDraft();
    render();
  }

  /* Live category preview on the complaint form.
     Advisory only: the stored category and severity are decided server-side
     at submit time by Categorizer::categorize(). Severity is never shown
     here, because a resident must not see it. */
  var narration = document.querySelector('[data-live-category]');
  if (narration) {
    var idle   = document.querySelector('[data-cat-idle]');
    var result = document.querySelector('[data-cat-result]');
    var nameEl = document.querySelector('[data-cat-name]');
    var deptEl = document.querySelector('[data-cat-dept]');
    var csrf   = document.querySelector('input[name="csrf"]');
    var url    = narration.getAttribute('data-live-category');
    var timer  = null;

    function clearSuggestion() {
      if (result) result.hidden = true;
      if (idle)   idle.hidden = false;
      if (nameEl) nameEl.textContent = '';
      var aiBox = document.querySelector('[data-ai-suggest]');
      if (aiBox) aiBox.hidden = true;
    }

    /* Taking the suggestion switches the panel to Re-categorize and selects
       it, rather than applying anything behind the officer's back. */
    var aiUse = document.querySelector('[data-ai-use]');
    if (aiUse) {
      aiUse.addEventListener('click', function () {
        var box = document.querySelector('[data-ai-suggest]');
        var id  = box && box.dataset.aiCategoryId;
        if (!id) return;

        var picker = document.querySelector('[data-cat-picker]');
        var select = document.getElementById('category_id');
        var recat  = document.querySelector('[data-cat-choice][value="recategorize"]');

        if (recat) { recat.checked = true; recat.dispatchEvent(new Event('change', {bubbles:true})); }
        if (picker) picker.hidden = false;
        if (select) select.value = id;
      });
    }

    narration.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var text = narration.value.trim();
        // Three characters is the engine's own floor — a keyword shorter than
        // that cannot match anything. A higher gate here meant a single real
        // word like "basura" never asked the server at all.
        if (text.length < 3) { clearSuggestion(); return; }

        var body = new FormData();
        body.append('narration', text);
        if (csrf) body.append('csrf', csrf.value);

        fetch(url, { method: 'POST', body: body })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            var sug = (data && data.suggestion) || {};
            if (!sug.category) { clearSuggestion(); return; }
            if (nameEl) nameEl.textContent = sug.category;
            if (deptEl) deptEl.textContent = sug.dept || '';
            // The case type within that department, or "to be set by staff".
            var typeEl = document.querySelector('[data-cat-type]');
            var typeNo = document.querySelector('[data-cat-type-none]');
            if (typeEl) { typeEl.textContent = sug.case_type || ''; typeEl.hidden = !sug.case_type; }
            if (typeNo) typeNo.hidden = !!sug.case_type;
            // The IDL panel confirms this without a second lookup.
            var idField = document.querySelector('[data-cat-id]');
            if (idField) idField.value = sug.category_id || '';
            if (idle)   idle.hidden = true;
            if (result) result.hidden = false;

            /* The model's suggestion, when it has one and it differs from
               the engine. The server withholds it when they agree. */
            var aiBox = document.querySelector('[data-ai-suggest]');
            if (aiBox) {
              var ai = data && data.ai;
              if (ai && ai.category) {
                var n = aiBox.querySelector('[data-ai-name]');
                var c = aiBox.querySelector('[data-ai-confidence]');
                var w = aiBox.querySelector('[data-ai-reason]');
                if (n) n.textContent = ai.category;
                if (c) c.textContent = ai.confidence
                       ? Math.round(ai.confidence * 100) + '% sigurado' : '';
                if (w) w.textContent = ai.reason || '';
                aiBox.dataset.aiCategoryId = ai.category_id || '';
                aiBox.hidden = false;
              } else {
                aiBox.hidden = true;
              }
            }
          })
          .catch(function () { /* the server decides anyway */ });
      }, 400);
    });
  }

  /* Password show/hide, as in the Log In design.
     The button label flips between Show and Hide. If JS is off the field
     simply stays masked, which is the safe default. */
  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.querySelector(btn.getAttribute('data-pw-toggle'));
      if (!input) return;
      var masked = input.type === 'password';
      input.type = masked ? 'text' : 'password';
      btn.textContent = masked ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', masked ? 'true' : 'false');
      input.focus();
    });
  });

  /* Profile menu in the header.
     Closes on a second click, on Escape, on clicking anywhere outside, and
     on tabbing away — a menu left hanging open over the page is worse than
     no menu. Escape returns focus to the avatar so keyboard users are not
     dropped at the top of the document. */
  var profileBtn  = document.querySelector('[data-profile-toggle]');
  var profileMenu = document.querySelector('[data-profile-dropdown]');
  if (profileBtn && profileMenu) {
    function closeProfile(refocus) {
      profileMenu.hidden = true;
      profileBtn.setAttribute('aria-expanded', 'false');
      if (refocus) profileBtn.focus();
    }
    function openProfile() {
      profileMenu.hidden = false;
      profileBtn.setAttribute('aria-expanded', 'true');
      var first = profileMenu.querySelector('a, button');
      if (first) first.focus();
    }

    profileBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      profileMenu.hidden ? openProfile() : closeProfile(false);
    });

    // A click inside the panel must not close it before the link fires.
    profileMenu.addEventListener('click', function (e) { e.stopPropagation(); });

    document.addEventListener('click', function () {
      if (!profileMenu.hidden) closeProfile(false);
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !profileMenu.hidden) closeProfile(true);
    });

    document.addEventListener('focusin', function (e) {
      if (profileMenu.hidden) return;
      if (!profileMenu.contains(e.target) && e.target !== profileBtn) closeProfile(false);
    });
  }

  /* Confirm or re-categorize, on the incident log.
     The engine's reading is a suggestion; the desk officer saw the incident,
     so nothing is applied until they choose. Picking Re-categorize reveals
     the list rather than showing it always, which would invite changing a
     category that was already right. */
  document.querySelectorAll('[data-cat-choice]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      var picker = document.querySelector('[data-cat-picker]');
      var select = document.getElementById('category_id');
      if (!picker) return;

      var recat = radio.value === 'recategorize' && radio.checked;
      picker.hidden = !recat;
      // Only demanded while it is the visible choice: a required field inside
      // a hidden block cannot be focused and would block the submit silently.
      if (select) {
        if (recat) select.setAttribute('required', 'required');
        else       select.removeAttribute('required');
      }
    });
  });

  /* "Leave a note?" before an IIR is filed against a complaint.
     The resident is waiting to hear something, so the prompt is a deliberate
     pause. Answering No still files the report — it only means they get no
     explanation with it. */
  var iirSubmit = document.querySelector('[data-iir-submit]');
  var noteDialog = document.querySelector('[data-iir-note-dialog]');
  if (iirSubmit && noteDialog) {
    var iirForm  = iirSubmit.form;
    var noteVal  = iirForm.querySelector('[data-iir-note-value]');
    var askStage = noteDialog.querySelector('[data-note-stage="ask"]');
    var wrStage  = noteDialog.querySelector('[data-note-stage="write"]');
    var noteBox  = noteDialog.querySelector('#iir-client-note');
    var sending  = false;

    iirForm.addEventListener('submit', function (e) {
      if (sending) return;                       // the second pass goes through
      e.preventDefault();

      // Let the report's own required fields be reported first, where they
      // are, rather than opening a dialog over an incomplete form.
      var fields = iirForm.querySelectorAll('input, select, textarea');
      for (var i = 0; i < fields.length; i++) {
        if (fields[i].offsetParent !== null && !fields[i].checkValidity()) {
          fields[i].reportValidity();
          return;
        }
      }

      noteDialog.hidden = false;
      askStage.hidden = false;
      wrStage.hidden = true;
      document.body.style.overflow = 'hidden';
    });

    function send() {
      sending = true;
      document.body.style.overflow = '';
      noteDialog.hidden = true;
      if (iirForm.requestSubmit) iirForm.requestSubmit();
      else iirForm.submit();
    }

    noteDialog.querySelector('[data-note-no]').addEventListener('click', function () {
      noteVal.value = '';
      send();
    });
    noteDialog.querySelector('[data-note-yes]').addEventListener('click', function () {
      askStage.hidden = true;
      wrStage.hidden = false;
      noteBox.focus();
    });
    noteDialog.querySelector('[data-note-back]').addEventListener('click', function () {
      wrStage.hidden = true;
      askStage.hidden = false;
    });
    noteDialog.querySelector('[data-note-send]').addEventListener('click', function () {
      noteVal.value = noteBox.value.trim();
      send();
    });
    noteDialog.addEventListener('click', function (e) {
      if (e.target === noteDialog) {
        noteDialog.hidden = true;
        document.body.style.overflow = '';
      }
    });
  }

  /* ── Attachments: attach, photograph, rename, remove ───────────────────
     Each block is wired on its own, because a case detail renders one per
     action dialog and they must not share state.

     A FileList is read-only and its entries cannot be renamed, so the chosen
     files live in an array here, are copied into a hidden input through a
     DataTransfer, and their display names travel alongside as JSON in the
     same order. The server pairs them up — which is what makes a rename
     change what is stored rather than only what is shown. */
  document.querySelectorAll('[data-attach]').forEach(function (root) {
    var MAX_BYTES = 8 * 1024 * 1024;
    var files = [];                                  // { file, name }

    var store  = root.querySelector('[data-attach-store]');
    var names  = root.querySelector('[data-attach-names]');
    var list   = root.querySelector('[data-attach-list]');
    var errBox = root.querySelector('[data-attach-error]');

    function sync() {
      var dt = new DataTransfer();
      files.forEach(function (f) { dt.items.add(f.file); });
      store.files = dt.files;
      names.value = JSON.stringify(files.map(function (f) { return f.name; }));
    }

    function showError(msg) {
      errBox.textContent = msg || '';
      errBox.hidden = !msg;
    }

    /* Keep the extension when renaming: the server checks it, and a file
       called "resibo" with no suffix would be rejected on submit. */
    function withExtension(newName, originalName) {
      var dot = originalName.lastIndexOf('.');
      var ext = dot > -1 ? originalName.slice(dot) : '';
      var base = newName.replace(/[\\/:*?"<>|]/g, '').trim();
      if (base === '') return originalName;
      return base.toLowerCase().endsWith(ext.toLowerCase()) ? base : base + ext;
    }

    function render() {
      list.innerHTML = '';
      list.hidden = files.length === 0;

      files.forEach(function (entry, i) {
        var cell = document.createElement('div');
        cell.className = 'attach-card';

        if (entry.file.type.indexOf('image/') === 0) {
          var img = document.createElement('img');
          img.src = URL.createObjectURL(entry.file);
          img.alt = entry.name;
          img.className = 'attach-thumb';
          img.onload = function () { URL.revokeObjectURL(img.src); };
          cell.appendChild(img);
        } else {
          var tag = document.createElement('span');
          tag.className = 'attach-kind';
          tag.textContent = 'PDF';
          cell.appendChild(tag);
        }

        var nameEl = document.createElement('span');
        nameEl.className = 'attach-name';
        nameEl.textContent = entry.name;
        nameEl.title = entry.name;
        cell.appendChild(nameEl);

        var tools = document.createElement('span');
        tools.className = 'attach-tools';

        var edit = document.createElement('button');
        edit.type = 'button';
        edit.className = 'attach-btn';
        edit.textContent = bL('Palitan', 'Rename');
        edit.title = bL('Palitan ang pangalan', 'Rename');
        edit.addEventListener('click', function () {
          var next = window.prompt(bL('Bagong pangalan ng file:', 'New file name:'), entry.name);
          if (next === null) return;                 // cancelled
          entry.name = withExtension(next, entry.file.name);
          sync();
          render();
        });
        tools.appendChild(edit);

        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'attach-btn attach-btn-remove';
        del.textContent = bL('Alisin', 'Remove');
        del.title = bL('Alisin ang file', 'Remove file');
        del.addEventListener('click', function () {
          files.splice(i, 1);
          sync();
          render();
          showError('');
        });
        tools.appendChild(del);

        cell.appendChild(tools);
        list.appendChild(cell);
      });
    }

    function addFiles(fileList) {
      var rejected = [];
      Array.prototype.forEach.call(fileList, function (f) {
        if (f.size > MAX_BYTES) { rejected.push(f.name + ' (masyadong malaki)'); return; }
        var dup = files.some(function (x) {
          return x.file.name === f.name && x.file.size === f.size
              && x.file.lastModified === f.lastModified;
        });
        if (!dup) files.push({ file: f, name: f.name });
      });
      sync();
      render();
      showError(rejected.length
        ? bL('Hindi naisama: ', 'Not included: ') + rejected.join(', ') + bL('. Hanggang 8 MB kada file.', '. Up to 8 MB per file.') : '');
    }

    root.querySelectorAll('[data-attach-input]').forEach(function (input) {
      input.addEventListener('change', function () {
        addFiles(input.files);
        input.value = '';                            // allow re-picking the same file
      });
    });

    /* ── Camera ─────────────────────────────────────────────────────────── */
    var camTile   = root.querySelector('[data-attach-camera]');
    var camModal  = root.querySelector('[data-attach-cam-modal]');
    var camVideo  = root.querySelector('[data-attach-cam-video]');
    var camShoot  = root.querySelector('[data-attach-cam-shoot]');
    var camStatus = root.querySelector('[data-attach-cam-status]');
    var camFallback = root.querySelector('[data-attach-camera-fallback]');
    var camStream = null;

    function cameraSupported() {
      return !!(window.navigator.mediaDevices && window.navigator.mediaDevices.getUserMedia);
    }
    function closeCam() {
      if (camStream) { camStream.getTracks().forEach(function (t) { t.stop(); }); camStream = null; }
      if (camVideo) camVideo.srcObject = null;
      if (camModal) camModal.hidden = true;
    }
    function openCam() {
      camModal.hidden = false;
      camShoot.disabled = true;
      camStatus.textContent = bL('Hinihintay ang pahintulot sa camera…', 'Waiting for camera permission…');

      // facingMode is a preference, not a demand: a laptop has one camera and
      // an exact constraint would fail outright there.
      window.navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
        .then(function (stream) {
          camStream = stream;
          camVideo.srcObject = stream;
          camShoot.disabled = false;
          camStatus.textContent = bL('Itutok sa ebidensya, pagkatapos pindutin ang Kunan.', 'Point it at the evidence, then press Capture.');
        })
        .catch(function () {
          closeCam();
          if (camFallback) camFallback.click();      // hand it to the device
        });
    }

    if (camTile && camModal) {
      camTile.addEventListener('click', function (e) {
        if (!cameraSupported()) return;              // let the input take over
        e.preventDefault();
        openCam();
      });
      root.querySelectorAll('[data-attach-cam-cancel]').forEach(function (b) {
        b.addEventListener('click', closeCam);
      });
      camModal.addEventListener('click', function (e) { if (e.target === camModal) closeCam(); });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !camModal.hidden) closeCam();
      });

      camShoot.addEventListener('click', function () {
        if (!camStream) return;
        var w = camVideo.videoWidth, h = camVideo.videoHeight;
        if (!w || !h) return;

        var canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        canvas.getContext('2d').drawImage(camVideo, 0, 0, w, h);

        canvas.toBlob(function (blob) {
          if (!blob) { closeCam(); return; }
          var stamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19);
          var file = new File([blob], 'camera-' + stamp + '.jpg', { type: 'image/jpeg' });
          if (file.size > MAX_BYTES) showError(bL('Masyadong malaki ang larawan. Subukan muli.', 'The photo is too large. Try again.'));
          else { files.push({ file: file, name: file.name }); sync(); render(); showError(''); }
          closeCam();
        }, 'image/jpeg', 0.85);
      });
    }

    sync();
  });

  /* Repeatable contact numbers on the add-employee form.
     Staff often carry a personal and an office line, so one field would force
     a choice. The last row keeps its input but loses its remove button, so
     the field cannot be taken away entirely. */
  document.querySelectorAll('[data-contact-list]').forEach(function (list) {
    var addBtn = document.querySelector('[data-contact-add]');

    function refresh() {
      var rows = list.querySelectorAll('[data-contact-row]');
      rows.forEach(function (row) {
        var btn = row.querySelector('[data-contact-remove]');
        if (btn) btn.disabled = rows.length === 1;
      });
    }
    function wire(row) {
      var btn = row.querySelector('[data-contact-remove]');
      if (!btn) return;
      btn.addEventListener('click', function () {
        if (list.querySelectorAll('[data-contact-row]').length > 1) {
          row.remove();
          refresh();
        }
      });
    }

    if (addBtn) {
      addBtn.addEventListener('click', function () {
        var copy = list.querySelector('[data-contact-row]').cloneNode(true);
        var input = copy.querySelector('input');
        input.value = '';
        input.removeAttribute('id');            // ids must stay unique
        wire(copy);
        list.appendChild(copy);
        refresh();
        input.focus();
      });
    }
    list.querySelectorAll('[data-contact-row]').forEach(wire);
    refresh();
  });

  /* Reports: the period suggests the other date.
     Fill in either end and the other follows from the chosen period, so a
     Monthly report needs one date rather than two that have to agree. The
     suggestion is only ever a starting point — both fields stay editable, and
     the field the reader last touched is never the one that moves.

     Months are calendar months, not 30 days: a Monthly report starting 1
     January ends on the 31st, and one starting 1 February on the 28th. Fixed
     day counts would be wrong in eleven months of twelve, and would disagree
     with the window the server actually computes. */
  var periodSelect = document.querySelector('[data-period-select]');
  var startDate    = document.querySelector('[data-period-start]');
  var endDate      = document.querySelector('[data-period-end]');

  if (periodSelect && startDate && endDate) {
    /* Days for the short periods, months for the long ones — matching the
       DateInterval the server uses for each. */
    var spans = {
      Daily:     { days: 1 },
      Weekly:    { days: 7 },
      Monthly:   { months: 1 },
      Quarterly: { months: 3 },
      Semestral: { months: 6 },
      Annually:  { months: 12 }
    };

    var iso = function (d) {
      return d.getFullYear() + '-'
           + String(d.getMonth() + 1).padStart(2, '0') + '-'
           + String(d.getDate()).padStart(2, '0');
    };

    /* Shift by a whole span, forwards or back, then step one day so the
       window is inclusive: 1 Jan plus a month, minus a day, is 31 Jan. */
    var shift = function (value, forward) {
      var d = new Date(value + 'T00:00:00');
      if (isNaN(d.getTime())) return null;

      var span = spans[periodSelect.value] || spans.Monthly;
      var step = forward ? 1 : -1;

      if (span.months) {
        // Going backwards, add the day first: one month back from 31 March
        // would otherwise overflow into March again, since February is short.
        if (!forward) d.setDate(d.getDate() + 1);
        var day = d.getDate();
        d.setMonth(d.getMonth() + step * span.months);
        // setMonth rolls over when the target month is shorter, so a date
        // that has moved on is pulled back to that month's last day.
        if (d.getDate() !== day) d.setDate(0);
        if (forward) d.setDate(d.getDate() - 1);
      } else {
        d.setDate(d.getDate() + step * (span.days - 1));
      }
      return iso(d);
    };

    /* Whichever field was touched last stays put; the other follows. */
    var edited = null;
    var suggest = function () {
      if (edited === 'start' && startDate.value) {
        endDate.value = shift(startDate.value, true) || endDate.value;
      } else if (edited === 'end' && endDate.value) {
        startDate.value = shift(endDate.value, false) || startDate.value;
      } else if (startDate.value) {
        endDate.value = shift(startDate.value, true) || endDate.value;
      } else if (endDate.value) {
        startDate.value = shift(endDate.value, false) || startDate.value;
      }
    };

    startDate.addEventListener('input', function () { edited = 'start'; suggest(); });
    endDate.addEventListener('input',   function () { edited = 'end';   suggest(); });
    periodSelect.addEventListener('change', suggest);
  }

  /* Repeatable field groups.

     Three screens need the same thing — add another involved person, another
     attendee, another official — so the behaviour lives here once rather than
     three times. Mark a container [data-repeat], the template row inside it
     [data-repeat-row], and put [data-repeat-add="<name>"] on the button; the
     name matches [data-repeat="<name>"].

     A cloned row is emptied, not copied: duplicating whatever the first row
     already says is never what someone adding a second person meant. */
  document.querySelectorAll('[data-repeat]').forEach(function (list) {
    var name   = list.getAttribute('data-repeat');
    var addBtn = document.querySelector('[data-repeat-add="' + name + '"]');
    if (!addBtn) return;

    var max = parseInt(list.getAttribute('data-repeat-max') || '20', 10);

    function rows() { return list.querySelectorAll('[data-repeat-row]'); }

    function refresh() {
      var n = rows().length;
      rows().forEach(function (row, i) {
        var btn = row.querySelector('[data-repeat-remove]');
        /* The last row keeps its fields but loses its remove button: the
           group should never be able to disappear entirely. */
        if (btn) btn.disabled = n === 1;

        var label = row.querySelector('[data-repeat-index]');
        if (label) label.textContent = String(i + 1);

        /* Names carry an explicit row number rather than a bare [].

           An unchecked checkbox sends nothing at all, so with plain []
           arrays a person who ticked nothing on row 1 would have row 2's
           ticks land against row 1 — silently attributing a role to the
           wrong name. Numbering every field in the row keeps them together
           however few boxes are ticked, and renumbering on removal closes
           the gap a deleted row would leave. */
        row.querySelectorAll('[data-repeat-name]').forEach(function (field) {
          field.name = field.getAttribute('data-repeat-name')
                            .replace('{i}', String(i));
        });
      });
      addBtn.disabled = n >= max;
    }

    function wire(row) {
      var btn = row.querySelector('[data-repeat-remove]');
      if (!btn || btn.dataset.wired) return;
      btn.dataset.wired = '1';
      btn.addEventListener('click', function () {
        if (rows().length > 1) { row.remove(); refresh(); }
      });
    }

    addBtn.addEventListener('click', function () {
      if (rows().length >= max) return;

      var copy = rows()[0].cloneNode(true);

      /* cloneNode copies data attributes, so the clone's remove button
         arrives already marked as wired and wire() would skip it — leaving
         every added row impossible to remove. Clearing the mark first is what
         makes the clone a fresh row rather than a copy of a wired one. */
      copy.querySelectorAll('[data-repeat-remove]').forEach(function (btn) {
        delete btn.dataset.wired;
        btn.disabled = false;
      });

      copy.querySelectorAll('input, textarea, select').forEach(function (field) {
        if (field.type === 'checkbox' || field.type === 'radio') {
          field.checked = field.defaultChecked;
        } else if (field.tagName === 'SELECT') {
          field.selectedIndex = 0;
        } else {
          field.value = '';
        }
        /* ids must stay unique, and a label pointing at the wrong row's
           field would focus the wrong box. */
        if (field.id) {
          var old = field.id;
          field.removeAttribute('id');
          var lbl = copy.querySelector('label[for="' + old + '"]');
          if (lbl) lbl.removeAttribute('for');
        }
      });

      wire(copy);
      list.appendChild(copy);
      refresh();

      var first = copy.querySelector('input:not([type=hidden]), textarea, select');
      if (first) first.focus();
    });

    rows().forEach(wire);
    refresh();
  });

  /* Ask for a reason before submitting.

     A form marked [data-reason-form] holds its submit until the reason modal
     comes back. The reason is optional by design — Skip submits without one —
     because a required box would only teach people to type "x" to get past
     it, which is worse than an honest blank.

     Used where the control is a small icon with no room for a textbox beside
     it: archiving one keyword out of hundreds, for instance. */
  (function () {
    var forms = document.querySelectorAll('[data-reason-form]');
    if (!forms.length) return;

    /* One modal reused by every form on the page, built here rather than
       repeated in the markup for each of several hundred keywords. */
    var backdrop = document.createElement('div');
    backdrop.className = 'dialog-backdrop';
    backdrop.style.zIndex = '120';
    backdrop.hidden = true;
    backdrop.innerHTML =
      '<div class="dialog" role="dialog" aria-modal="true" aria-labelledby="reason-title">' +
        '<h3 class="dialog-title" id="reason-title">' + bL('Isulat ang dahilan ng pag-archive', 'State the reason of archiving') + '</h3>' +
        '<p class="dialog-body" data-reason-what></p>' +
        '<div class="field">' +
          '<label for="reason-text">' + bL('Dahilan', 'Reason') + '</label>' +
          '<textarea class="input" id="reason-text" style="min-height:84px" ' +
                   'placeholder="' + bL('Bakit ito inaalis? Makikita ito sa talaan.', 'Why is it being removed? This shows in the record.') + '"></textarea>' +
        '</div>' +
        '<div class="dialog-actions">' +
          '<button type="button" class="btn btn-ghost" data-reason-cancel>' + bL('Kanselahin', 'Cancel') + '</button>' +
          '<button type="button" class="btn btn-secondary" data-reason-skip>' + bL('Laktawan', 'Skip') + '</button>' +
          '<button type="button" class="btn btn-primary" data-reason-submit>' + bL('Isumite', 'Submit') + '</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(backdrop);

    var box    = backdrop.querySelector('textarea');
    var what   = backdrop.querySelector('[data-reason-what]');
    var active = null;
    var lastFocused = null;

    function open(form) {
      active = form;
      lastFocused = document.activeElement;
      what.textContent = form.getAttribute('data-reason-what') || '';
      what.hidden = !what.textContent;
      box.value = '';
      backdrop.hidden = false;
      box.focus();
    }

    function close() {
      backdrop.hidden = true;
      active = null;
      /* Focus goes back where it came from, or a keyboard user is dropped at
         the top of the page with no idea which row they just acted on. */
      if (lastFocused && lastFocused.focus) lastFocused.focus();
    }

    function send(withReason) {
      if (!active) return;
      var field = active.querySelector('[data-reason-target]');
      if (field) field.value = withReason ? box.value.trim() : '';
      var form = active;
      active = null;
      backdrop.hidden = true;
      form.submit();          /* bypasses this handler, which is the point */
    }

    backdrop.querySelector('[data-reason-submit]').addEventListener('click', function () { send(true); });
    backdrop.querySelector('[data-reason-skip]').addEventListener('click', function () { send(false); });
    backdrop.querySelector('[data-reason-cancel]').addEventListener('click', close);

    backdrop.addEventListener('click', function (e) {
      if (e.target === backdrop) close();      /* click outside to dismiss */
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !backdrop.hidden) close();
    });

    forms.forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (active === form) return;           /* already answered */
        e.preventDefault();
        open(form);
      });
    });
  })();

  /* Search results dialog on the Cases board.
     The results are rendered into a dialog rather than a list under the
     status cards, so a staff member searching a tracking number does not
     have to scroll past the whole board to find it. It opens on load
     because the page only renders it when a search was actually run. */
  var searchDialog = document.querySelector('[data-search-dialog]');
  if (searchDialog) {
    var closeSearch = function () {
      searchDialog.hidden = true;
      document.body.style.overflow = '';
    };
    searchDialog.hidden = false;
    document.body.style.overflow = 'hidden';

    searchDialog.querySelectorAll('[data-search-close]').forEach(function (b) {
      b.addEventListener('click', closeSearch);
    });
    searchDialog.addEventListener('click', function (e) {
      if (e.target === searchDialog) closeSearch();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !searchDialog.hidden) closeSearch();
    });
  }

  /* Mobile drawer.
     Opens from the burger, closes on the backdrop, on Escape, or on picking
     a destination. Focus moves into the drawer and returns to the burger on
     close, so keyboard and screen-reader users are not stranded. */
  var burger   = document.querySelector('[data-drawer-open]');
  var backdrop = document.querySelector('[data-drawer-backdrop]');
  if (burger && backdrop) {
    var drawer = backdrop.querySelector('.drawer');

    function openDrawer() {
      backdrop.hidden = false;
      burger.setAttribute('aria-expanded', 'true');
      document.body.style.overflow = 'hidden';   // stop the page behind scrolling
      var first = drawer.querySelector('a');
      if (first) first.focus();
    }
    function closeDrawer() {
      backdrop.hidden = true;
      burger.setAttribute('aria-expanded', 'false');
      document.body.style.overflow = '';
      burger.focus();
    }

    burger.addEventListener('click', openDrawer);

    // Only the backdrop itself closes, not a click inside the panel.
    backdrop.addEventListener('click', function (e) {
      if (e.target === backdrop) closeDrawer();
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !backdrop.hidden) closeDrawer();
    });

    // Returning to desktop while the drawer is open would leave the page
    // unscrollable, since the sidebar takes over and the drawer is hidden.
    window.addEventListener('resize', function () {
      if (window.innerWidth > 860 && !backdrop.hidden) closeDrawer();
    });
  }

  /* Numeric-only fields: the contact number and the OTP box.
     maxlength already caps the length, but a paste can carry spaces, dashes
     or a +63 prefix, so strip to digits on every input. Purely a
     convenience — both fields are re-validated on the server. */
  document.querySelectorAll('[data-digits-only]').forEach(function (input) {
    function clean() {
      var before = input.value;
      var after  = before.replace(/\D/g, '');
      var max    = parseInt(input.getAttribute('maxlength') || '0', 10);
      if (max > 0) after = after.slice(0, max);
      if (after !== before) {
        var pos = input.selectionStart - (before.length - after.length);
        input.value = after;
        try { input.setSelectionRange(pos, pos); } catch (e) { /* type=tel may refuse */ }
      }
    }
    input.addEventListener('input', clean);
    input.addEventListener('paste', function () { setTimeout(clean, 0); });
  });

  /* Live hint on the contact number, so the rule is visible before submit. */
  var contact = document.getElementById('contact_no');
  var hint    = document.querySelector('[data-hint-for="contact_no"]');
  if (contact && hint) {
    contact.addEventListener('input', function () {
      var v = contact.value;
      if (v === '') { hint.textContent = bL('11 digits, nagsisimula sa 09', '11 digits, starting with 09'); hint.className = 'field-hint'; return; }
      if (!/^09/.test(v.slice(0, 2)) && v.length >= 2) {
        hint.textContent = bL('Dapat magsimula sa 09.', 'Must start with 09.'); hint.className = 'field-hint is-bad';
      } else if (v.length < 11) {
        hint.textContent = (11 - v.length) + ' digit pa.'; hint.className = 'field-hint';
      } else {
        hint.textContent = bL('Wastong format.', 'Valid format.'); hint.className = 'field-hint is-ok';
      }
    });
  }

  /* Print / Save as PDF. The @media print rules strip the interface, so the
     browser's own dialog produces the sheet on its own — no new window, which
     popup blockers would eat. */
  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });

  /* Case action dialog.
     Three stages in one form: an optional choice step, the fields, then a
     Yes/No confirm that echoes back what was typed. Everything is one <form>,
     so the whole thing posts once. Without JS every stage is visible and the
     form still submits — the confirm step is a safeguard, not a gate. */
  document.querySelectorAll('[data-dialog]').forEach(function (backdrop) {
    var form    = backdrop.querySelector('form');
    var choice  = backdrop.querySelector('[data-stage="choice"]');
    var stForm  = backdrop.querySelector('[data-stage="form"]');
    var confirm = backdrop.querySelector('[data-stage="confirm"]');
    var opener  = document.querySelector('[data-dialog-open="' + backdrop.dataset.dialog + '"]');
    if (!form) return;

    function show(stage) {
      [choice, stForm, confirm].forEach(function (s) { if (s) s.hidden = true; });
      if (stage) stage.hidden = false;
    }
    function open() {
      backdrop.hidden = false;
      document.body.style.overflow = 'hidden';
      show(choice || stForm);
    }
    function close() {
      backdrop.hidden = true;
      document.body.style.overflow = '';
      if (opener) opener.focus();
    }

    if (opener) opener.addEventListener('click', open);

    backdrop.addEventListener('click', function (e) { if (e.target === backdrop) close(); });
    backdrop.querySelectorAll('[data-dialog-close]').forEach(function (b) {
      b.addEventListener('click', close);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !backdrop.hidden) close();
    });

    /* The dialogs that record an observation refuse an empty submission.
       Checked here as well as on the server so the person is told before the
       confirm stage rather than after the round trip. The server check is the
       one that counts; this is only courtesy. */
    function hasSomething() {
      var note = stForm.querySelector('[data-dialog-note]');
      if (note && note.value.trim() !== '') return true;

      var extra = stForm.querySelectorAll('[data-note-body]');
      for (var i = 0; i < extra.length; i++) {
        if (extra[i].value.trim() !== '') return true;
      }

      var store = stForm.querySelector('[data-attach-store]');
      if (store && store.files && store.files.length) return true;

      /* A monitoring form counts, and so does moving the category or the
         assignee: validating a case by correcting what it is filed under is a
         real action even with nothing typed. */
      var monFilled = stForm.querySelector('[data-mon-filled]');
      if (monFilled && monFilled.value === '1') return true;

      var sel = stForm.querySelectorAll('select[name="category_id"], select[name="assign_to"]');
      for (var j = 0; j < sel.length; j++) {
        if (sel[j].value !== '' && sel[j].value !== sel[j].getAttribute('data-initial')) return true;
      }
      var ct = stForm.querySelector('select[name="case_class"]');
      if (ct && ct.value !== (ct.getAttribute('data-initial') || '')) return true;
      return false;
    }

    /* Show the chosen filename, since the real input is hidden behind a label. */
    var file = backdrop.querySelector('[data-dialog-file]');
    var fname = backdrop.querySelector('[data-dialog-filename]');
    if (file && fname) {
      file.addEventListener('change', function () {
        fname.textContent = file.files.length ? file.files[0].name : '';
      });
    }

    /* Update Case Status reveals what that status needs.
       Schedule asks for a date and time, Forward asks which agencies. The
       fields are required only while visible: a required input inside a
       hidden block cannot be focused, and the browser then refuses the
       submit without saying why. */
    var statusSelect = backdrop.querySelector('[data-status-select]');
    if (statusSelect) {
      var conditionals = backdrop.querySelectorAll('[data-when-status]');

      var syncStatusFields = function () {
        conditionals.forEach(function (blockEl) {
          var on = blockEl.getAttribute('data-when-status') === statusSelect.value;
          blockEl.hidden = !on;
          blockEl.querySelectorAll('[data-status-required]').forEach(function (f) {
            if (on) f.setAttribute('required', 'required');
            else    f.removeAttribute('required');
          });
        });
      };
      statusSelect.addEventListener('change', syncStatusFields);
      syncStatusFields();
    }

    /* Forward: as many agencies as the case actually went to. */
    var agencyList = backdrop.querySelector('[data-agency-list]');
    var agencyAdd  = backdrop.querySelector('[data-agency-add]');
    if (agencyList && agencyAdd) {
      var refreshAgencyRows = function () {
        var rows = agencyList.querySelectorAll('[data-agency-row]');
        rows.forEach(function (row) {
          // The last remaining row keeps its input but loses its remove
          // button, so the field cannot be taken away entirely.
          var btn = row.querySelector('[data-agency-remove]');
          if (btn) btn.disabled = rows.length === 1;
        });
      };

      var wireRemove = function (row) {
        var btn = row.querySelector('[data-agency-remove]');
        if (!btn) return;
        btn.addEventListener('click', function () {
          if (agencyList.querySelectorAll('[data-agency-row]').length > 1) {
            row.remove();
            refreshAgencyRows();
          }
        });
      };

      agencyAdd.addEventListener('click', function () {
        var copy = agencyList.querySelector('[data-agency-row]').cloneNode(true);
        var input = copy.querySelector('input');
        input.value = '';
        wireRemove(copy);
        agencyList.appendChild(copy);
        refreshAgencyRows();
        input.focus();
      });

      agencyList.querySelectorAll('[data-agency-row]').forEach(wireRemove);
      refreshAgencyRows();
    }

    /* Dispose As: Escalated names where the case is going, the other
       verdicts do not. The office fields are required only while visible,
       because a required input inside a hidden block cannot be focused and
       the browser then refuses the submit without saying why. */
    var disposeSelect = backdrop.querySelector('[data-dispose-select]');
    if (disposeSelect) {
      var disposeBlocks = backdrop.querySelectorAll('[data-when-dispose]');
      var syncDispose = function () {
        disposeBlocks.forEach(function (blockEl) {
          var on = blockEl.getAttribute('data-when-dispose') === disposeSelect.value;
          blockEl.hidden = !on;
          blockEl.querySelectorAll('[data-dispose-required]').forEach(function (f) {
            if (on) f.setAttribute('required', 'required');
            else    f.removeAttribute('required');
          });
        });
      };
      /* Some verdicts must go past the Admin whatever "State As" says, so
         the option that would skip them is withdrawn rather than left to be
         refused on submit. Disabled and deselected, not hidden: an option
         that vanishes makes the control look broken. */
      var stateSelect = backdrop.querySelector('[name="state_as"]');
      var syncStateAs = function () {
        if (!stateSelect) return;
        var opt = disposeSelect.options[disposeSelect.selectedIndex];
        var mustAsk = !!(opt && opt.getAttribute('data-requires-admin'));
        Array.prototype.forEach.call(stateSelect.options, function (o) {
          if (o.value !== 'Approved') return;
          o.disabled = mustAsk;
          if (mustAsk && stateSelect.value === 'Approved') stateSelect.value = 'For Approval';
          o.textContent = mustAsk ? bL('Approved (kailangan ng Admin)', 'Approved (needs the Admin)') : 'Approved';
        });
      };

      disposeSelect.addEventListener('change', function () { syncDispose(); syncStateAs(); });
      syncDispose();
      syncStateAs();
    }

    /* "Choose an action" hands over to the chosen action's own dialog rather
       than trying to be every dialog at once. Undo, Redo and Reopen all end
       somewhere the staff member picks, and each destination already has a
       modal that asks the right questions. */
    var chooser = backdrop.querySelector('[data-choose-action]');
    if (chooser) {
      var chooseSubmit = backdrop.querySelector('[data-to-confirm]');
      if (chooseSubmit) {
        chooseSubmit.addEventListener('click', function (e) {
          var picked = chooser.value;
          if (!picked) return;
          var target = document.querySelector(
            '[data-dialog="' + picked.replace(/\W/g, '') + '-' + chooser.getAttribute('data-case') + '"]');
          if (target) {
            /* Stop this dialog's own submit: the chosen action's dialog is
               what will post, carrying the fact that it came from an Undo. */
            e.preventDefault();
            e.stopImmediatePropagation();
            backdrop.hidden = true;
            var carry = target.querySelector('[name="undo_from"]');
            if (carry) carry.value = backdrop.getAttribute('data-dialog');
            target.hidden = false;
          }
        }, true);
      }
    }

    /* What must be supplied before Submit will go.

       Checked here as well as on the server so the person is told before the
       confirm step rather than after the round trip. The server check is the
       one that counts; this is courtesy. */
    function hasAnyInput() {
      var note = stForm.querySelector('[data-dialog-note]');
      if (note && note.value.trim() !== '') return true;
      var store = stForm.querySelector('[data-attach-store]');
      if (store && store.files && store.files.length) return true;
      return false;
    }

    function hasProceedingSheet() {
      var sheet = stForm.querySelector('[data-sheet="ps"]');
      if (!sheet) return true;
      /* A date is the one field that makes a proceeding real. Without it
         there is nothing to put in the calendar and nothing to tell the
         parties, so it is what "filed a PS form" means. */
      var date = sheet.querySelector('[name="ps_date"]');
      return !!(date && date.value);
    }

    function warn(el, message) {
      if (!el) return;
      el.setCustomValidity(message);
      el.reportValidity();
      el.setCustomValidity('');
    }

    /* Stage 2 -> 3. Let the browser's own validation run first,
    /* Stage 2 -> 3. Let the browser's own validation run first, so a missing
       required field is reported where it is, not after a stage change. */
    var toConfirm = backdrop.querySelector('[data-to-confirm]');
    if (toConfirm) {
      toConfirm.addEventListener('click', function () {
        var fields = stForm.querySelectorAll('input, select, textarea');
        for (var i = 0; i < fields.length; i++) {
          if (fields[i].offsetParent !== null && !fields[i].checkValidity()) {
            fields[i].reportValidity();
            return;
          }
        }
        var needs = toConfirm.getAttribute('data-needs');
        if (needs === 'input' && !hasAnyInput()) {
          warn(stForm.querySelector('[data-dialog-note]'),
               bL('Kailangan ng kahit isa: note, larawan, o file.', 'At least one is required: note, photo, or file.'));
          return;
        }
        if (needs === 'ps' && !hasProceedingSheet()) {
          var psDate = stForm.querySelector('[name="ps_date"]');
          warn(psDate, bL('Kailangang punan ang Proceeding Sheet Form bago maisumite.', 'The Proceeding Sheet Form must be filled in before submitting.'));
          if (psDate) psDate.focus();
          return;
        }
        fillEchoes(backdrop);
        show(confirm);
      });
    }

    var back = backdrop.querySelector('[data-back-form]');
    if (back) back.addEventListener('click', function () { show(stForm); });
  });

  /* Copy what was entered into the confirm stage, so the person sees exactly
     what they are about to submit rather than a generic prompt. */
  function fillEchoes(root) {
    root.querySelectorAll('[data-echo-for]').forEach(function (out) {
      var src = document.getElementById(out.getAttribute('data-echo-for'));
      if (!src) return;
      var val = src.tagName === 'SELECT'
        ? (src.options[src.selectedIndex] || {}).text || ''
        : src.value;
      val = (val || '').trim();
      out.textContent = val === '' ? '—' : val;
    });

    root.querySelectorAll('[data-echo-datetime]').forEach(function (out) {
      var ids = out.getAttribute('data-echo-datetime').split('|');
      var d = document.getElementById(ids[0]);
      var t = document.getElementById(ids[1]);
      if (!d || !t || !d.value || !t.value) { out.textContent = '—'; return; }
      var when = new Date(d.value + 'T' + t.value);
      out.textContent = isNaN(when)
        ? d.value + ' ' + t.value
        : when.toLocaleDateString(undefined, { month: 'long', day: 'numeric', year: 'numeric' })
          + ' · ' + when.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    });
  }

  /* Confirm on submit, for the Yes/No prompt every workflow action carries.
     Bound to the form rather than the button so it fires however the form is
     submitted, including Enter in a text field. */
  document.querySelectorAll('[data-confirm-submit]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.confirm(form.getAttribute('data-confirm-submit'))) {
        e.preventDefault();
      }
    });
  });

  /* Confirm before anything destructive. */
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!window.confirm(el.getAttribute('data-confirm'))) e.preventDefault();
    });
  });

  /* Submit a filter form as soon as a select changes. */
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  /* Toggle a panel: <button data-toggle="#id"> */
  document.querySelectorAll('[data-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = document.querySelector(btn.getAttribute('data-toggle'));
      if (target) target.hidden = !target.hidden;
    });
  });
})();

/* --------------------------------------------------------------------------
   Profile menu — close it when the page is clicked elsewhere.

   <details> gives the open/close, the keyboard and the screen-reader
   behaviour for free, but it stays open until its own summary is clicked
   again. A menu that survives a click on the page behind it feels stuck.
   -------------------------------------------------------------------------- */
document.addEventListener('click', function (e) {
  document.querySelectorAll('details.profile-menu[open]').forEach(function (menu) {
    if (!menu.contains(e.target)) menu.removeAttribute('open');
  });
});

document.addEventListener('keydown', function (e) {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('details.profile-menu[open]').forEach(function (menu) {
    menu.removeAttribute('open');
    var s = menu.querySelector('summary');
    if (s) s.focus();
  });
});

/* --------------------------------------------------------------------------
   Incident & Dispatch Log — review before submitting.

   A dispatch log is written while somebody is standing at the desk, and the
   first chance to check it should not be after it exists. The review is built
   from the live fields rather than kept as a second copy, so it cannot drift
   out of step with what will actually be sent.
   -------------------------------------------------------------------------- */
(function () {
  /* The button first, and the form is whichever one contains it.
     This used to take document.querySelector('form') — the FIRST form on the
     page — which in the signed-in layout is the one in the header, not the
     incident form. Every lookup after it then came back null, the script threw
     on the first addEventListener, and the button did nothing at all: no
     error the user could see, no review page, no submit. */
  var reviewBtn = document.querySelector('[data-idl-review]');
  if (!reviewBtn) return;

  var root = reviewBtn.closest('form');
  if (!root) return;

  var panel    = root.querySelector('[data-idl-review-panel]');
  var summary  = root.querySelector('[data-idl-summary]');
  var backBtn  = root.querySelector('[data-idl-back]');
  var status   = root.querySelector('[data-idl-status]');
  var hint     = root.querySelector('[data-idl-hint]');

  if (!panel || !summary || !backBtn) return;

  /* The sections that make up the form, so they can be put aside while the
     review is up and brought back unchanged. */
  var sections = Array.prototype.filter.call(
    root.querySelectorAll(':scope > .box'),
    function (b) { return b !== panel; });

  function showHint() {
    if (!status || !hint) return;
    var o = status.options[status.selectedIndex];
    hint.textContent = o ? (o.getAttribute('data-hint') || '') : '';
  }
  if (status) { status.addEventListener('change', showHint); showHint(); }

  /* The field's own label, or null when it has none.
     A control with no label is an internal one — the radio that records which
     category suggestion was taken, for instance — and listing it under its
     raw form name ("category_choice = confirm") tells the officer nothing and
     looks like a fault. */
  function labelFor(field) {
    if (field.id) {
      var l = root.querySelector('label[for="' + field.id + '"]');
      if (l) return l.textContent.trim();
    }
    var wrap = field.closest('label');
    if (wrap) return wrap.textContent.trim();
    return null;
  }

  function build() {
    summary.innerHTML = '';
    var seen = {};

    Array.prototype.forEach.call(
      root.querySelectorAll('input, select, textarea'),
      function (f) {
        if (!f.name || f.type === 'hidden' || f.type === 'file') return;

        /* Radios and checkboxes here are mechanism, not content — which of
           two category suggestions was taken, for instance. Their stored
           value is a token ("confirm") that means nothing on a review sheet.
           What the officer typed and chose is in the text fields and the
           dropdowns, and that is what this page is for. */
        if (f.type === 'checkbox' || f.type === 'radio') return;
        var v = (f.value || '').trim();
        if (v === '') return;

        /* Repeated fields (several names on one side) are gathered into one
           row rather than listed as several identical labels. */
        var label = labelFor(f);
        if (label === null) return;          // internal control; not the officer's input

        var key = f.name.replace(/\[\d*\]$/, '');
        if (seen[key]) { seen[key].value += ', ' + v; return; }
        seen[key] = { label: label, value: v };
      });

    var count = 0;
    Object.keys(seen).forEach(function (k) {
      var row = document.createElement('div');
      row.className = 'kv';
      var a = document.createElement('span'); a.className = 'kv-k'; a.textContent = seen[k].label;
      var b = document.createElement('span'); b.className = 'kv-v'; b.textContent = seen[k].value;
      row.appendChild(a); row.appendChild(b);
      summary.appendChild(row);
      count++;
    });

    if (!count) {
      var empty = document.createElement('p');
      empty.className = 'row-note';
      empty.textContent = bL('Wala pang naitalang detalye.', 'No details recorded yet.');
      summary.appendChild(empty);
    }
  }

  reviewBtn.addEventListener('click', function () {
    /* The browser's own validation first: reviewing an incomplete form and
       then being refused on submit wastes the check. */
    if (typeof root.reportValidity === 'function' && !root.reportValidity()) return;

    build();
    sections.forEach(function (b) { b.hidden = true; });
    panel.hidden = false;
    panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  backBtn.addEventListener('click', function () {
    panel.hidden = true;
    sections.forEach(function (b) { b.hidden = false; });
    sections[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
})();

/* --------------------------------------------------------------------------
   Philippine mobile numbers — 11 digits, told while typing.

   The browser's own pattern check only speaks at submit, by which time the
   person has moved on and has to come back. This says what is wrong as they
   type: how many digits are still missing, or that the number does not start
   with 09. The server re-checks all of it; this is courtesy, not security.

   Listened for on the document rather than bound to each field, because some
   forms add number rows after the page has loaded ("+ Magdagdag ng numero")
   and a field that did not exist at load time would otherwise be unchecked.
   -------------------------------------------------------------------------- */
(function () {
  function hintFor(field) {
    var hint = field.id
      ? document.querySelector('[data-hint-for="' + field.id + '"]')
      : null;
    /* A cloned row carries its own hint, so look beside the field first. */
    var next = field.nextElementSibling;
    if (next && next.classList && next.classList.contains('field-hint')) hint = next;
    if (!hint) {
      hint = document.createElement('span');
      hint.className = 'field-hint';
      field.insertAdjacentElement('afterend', hint);
    }
    return hint;
  }

  function check(field) {
    var digits = (field.value || '').replace(/\D/g, '').slice(0, 11);
    if (digits !== field.value) field.value = digits;

    var msg = '', tone = '';
    if (digits === '') {
      msg = '';
    } else if (digits.charAt(0) !== '0' || (digits.length >= 2 && digits.slice(0, 2) !== '09')) {
      msg = bL('Dapat magsimula sa 09.', 'Must start with 09.'); tone = 'bad';
    } else if (digits.length < 11) {
      var left = 11 - digits.length;
      msg = bL('Kulang pa ng ', 'Still missing ') + left + ' digit' + (left === 1 ? '' : 's') + '.'; tone = 'bad';
    } else {
      msg = bL('Tama ang bilang ng digits.', 'The number of digits is correct.'); tone = 'ok';
    }

    var hint = hintFor(field);
    hint.textContent = msg;
    hint.className = 'field-hint' + (tone ? ' field-hint-' + tone : '');

    /* Through the browser too, so a form cannot be submitted with a number
       this check has already rejected. */
    field.setCustomValidity(tone === 'bad' ? msg : '');
  }

  function isPhone(el) {
    return el && el.matches && el.matches('[data-ph-mobile]');
  }

  document.addEventListener('input',    function (e) { if (isPhone(e.target)) check(e.target); });
  document.addEventListener('focusout', function (e) { if (isPhone(e.target)) check(e.target); });

  /* Anything already filled in when the page loads — an edit form, or a form
     returned with the person's input after a refusal. */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ph-mobile]'), function (f) {
    if (f.value) check(f);
  });
})();

/* --------------------------------------------------------------------------
   Password strength — the four requirements, ticked off as they are met.

   The same four the server enforces, shown while typing rather than after a
   refused submit. Being told one missing requirement at a time, on three
   separate attempts, is how people end up with Password1!.
   -------------------------------------------------------------------------- */
(function () {
  var fields = document.querySelectorAll('[data-pw-rules]');
  if (!fields.length) return;

  var RULES = [
    { id: 'len', label: bL('Hindi bababa sa 9 na karakter', 'At least 9 characters'), test: function (v) { return v.length >= 9; } },
    { id: 'abc', label: bL('May letra', 'Has a letter'),                     test: function (v) { return /[A-Za-z]/.test(v); } },
    { id: 'num', label: bL('May numero', 'Has a number'),                    test: function (v) { return /\d/.test(v); } },
    { id: 'sym', label: bL('May espesyal na karakter', 'Has a special character'),      test: function (v) { return /[^A-Za-z0-9\s]/.test(v); } }
  ];

  Array.prototype.forEach.call(fields, function (field) {
    var list = document.createElement('ul');
    list.className = 'pw-rules';
    var items = {};

    RULES.forEach(function (r) {
      var li = document.createElement('li');
      li.className = 'pw-rule';
      li.textContent = r.label;
      list.appendChild(li);
      items[r.id] = li;
    });

    var host = field.closest('.field') || field.parentNode;
    host.appendChild(list);

    function check() {
      var v = field.value || '';
      var missing = [];
      RULES.forEach(function (r) {
        var ok = r.test(v);
        items[r.id].className = 'pw-rule' + (v === '' ? '' : (ok ? ' pw-rule-ok' : ' pw-rule-no'));
        if (!ok) missing.push(r.label.toLowerCase());
      });
      field.setCustomValidity(
        v === '' || missing.length === 0 ? '' : bL('Kulang pa ang password: ', 'The password still needs: ') + missing.join(', ') + '.');
    }

    field.addEventListener('input', check);
    check();
  });
})();


/* ── Image viewer ──────────────────────────────────────────────────────────
 * Photographs open inside the page rather than in a new tab.
 *
 * A new tab loses the case the reader was in the middle of, and shows the
 * file at its own size — a phone photo is several times the width of a
 * laptop screen. Here it is fitted to the window, and closing returns to
 * exactly where they were.
 *
 * Delegated from the document, so attachments added after load (or inside a
 * dialog) work without re-binding. Anything that is not an image is left
 * alone: a PDF still opens the way the browser prefers.
 */
(function () {
  var box = null;

  function build() {
    if (box) { return box; }

    box = document.createElement('div');
    box.className = 'lightbox';
    box.hidden = true;
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.innerHTML =
      '<button type="button" class="lightbox-close" aria-label="Close">&times;</button>' +
      '<figure class="lightbox-figure">' +
        '<img class="lightbox-img" alt="">' +
        '<figcaption class="lightbox-cap"></figcaption>' +
      '</figure>' +
      '<a class="lightbox-open" target="_blank" rel="noopener">' + bL('Buksan sa buong laki', 'Open the full size') + '</a>';

    /* The backdrop closes it, the figure does not — clicking the photograph
       itself should not dismiss the thing you are looking at. */
    box.addEventListener('click', function (e) {
      if (e.target === box || e.target.classList.contains('lightbox-close')) { close(); }
    });

    document.body.appendChild(box);
    return box;
  }

  function open(src, caption, label) {
    var el = build();
    el.querySelector('.lightbox-img').src = src;
    el.querySelector('.lightbox-img').alt = label || 'Attachment';
    el.querySelector('.lightbox-open').href = src;
    el.querySelector('.lightbox-cap').innerHTML = caption;
    el.hidden = false;
    /* The page behind must not scroll while this is over it. */
    document.body.style.overflow = 'hidden';
    el.querySelector('.lightbox-close').focus();
  }

  function close() {
    if (!box) { return; }
    box.hidden = true;
    box.querySelector('.lightbox-img').src = '';   // stop it holding the file
    document.body.style.overflow = '';
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('[data-lightbox]') : null;
    if (!link) { return; }

    e.preventDefault();

    var label = link.getAttribute('data-lightbox-name') || '';
    var meta  = link.getAttribute('data-lightbox-meta') || '';
    var cap   = (label ? '<b>' + label + '</b>' : '') + (meta ? '<span>' + meta + '</span>' : '');

    open(link.getAttribute('href'), cap, label);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && box && !box.hidden) { close(); }
  });
})();


/* ── The state in a panel's corner follows its switch ──────────────────────
 * The dot and the word show what is SAVED. The moment somebody flips the
 * switch the two disagree — the switch says off, the corner still says
 * "Naka-on" — and the reader cannot tell which is true.
 *
 * So the corner follows the switch immediately, and says "hindi pa naka-save"
 * until the form is saved. That is honest in both directions: it reflects
 * what the switch now says, while admitting the change is not yet stored.
 */
(function () {
  var rows = document.querySelectorAll('.switch-row');
  if (!rows.length) { return; }

  Array.prototype.forEach.call(rows, function (row) {
    var box  = row.closest('.box');
    var cb   = row.querySelector('input[type="checkbox"]');
    var flag = box ? box.querySelector('.state-flag') : null;
    if (!box || !cb || !flag) { return; }

    var dot   = flag.querySelector('.state-dot');
    var saved = cb.checked;

    cb.addEventListener('change', function () {
      if (dot) { dot.classList.toggle('is-on', cb.checked); }

      var word = cb.checked ? bL('Naka-on', 'On') : bL('Naka-off', 'Off');
      if (cb.checked !== saved) { word += bL(' · hindi pa naka-save', ' · not saved yet'); }

      /* Only the text node is replaced, so the dot element survives. */
      var node = flag.lastChild;
      while (node && node.nodeType !== 3) { node = node.previousSibling; }
      if (node) { node.textContent = ' ' + word; }
    });
  });
})();


/* ── Printing one attachment ───────────────────────────────────────────────
 * The browser's print dialog, given just the image and its label — not the
 * whole case page, which would run to several sheets of navigation before
 * reaching the photograph.
 *
 * A hidden iframe rather than a popup window: popups are blocked by default
 * in most browsers, and a blocked popup fails silently.
 */
(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-print-image]') : null;
    if (!btn) { return; }

    var src   = btn.getAttribute('data-src');
    var label = btn.getAttribute('data-label') || '';
    if (!src) { return; }

    var frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
    document.body.appendChild(frame);

    var doc = frame.contentWindow.document;
    doc.open();
    doc.write(
      '<!doctype html><html><head><title>' + label + '</title><style>' +
      'body{margin:0;font:12px system-ui;text-align:center}' +
      'img{max-width:100%;max-height:92vh;object-fit:contain}' +
      'p{margin:6px 0 0}' +
      '@page{margin:12mm}' +
      '</style></head><body>' +
      '<img src="' + src + '">' +
      (label ? '<p>' + label + '</p>' : '') +
      '</body></html>');
    doc.close();

    /* Wait for the image, or the sheet prints blank. */
    var img = doc.images[0];
    function go() {
      frame.contentWindow.focus();
      frame.contentWindow.print();
      /* Left in place briefly: removing it immediately cancels the dialog
         in some browsers. */
      setTimeout(function () { frame.remove(); }, 1000);
    }
    if (img && !img.complete) { img.onload = go; img.onerror = go; } else { go(); }
  });
})();

/* ── Pop-ups: action results, the resident's "file a complaint?" prompt,
      and the Timeline / Gallery panels ─────────────────────────────────── */
(function () {
  'use strict';

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }

  function lockScroll(on) { document.body.style.overflow = on ? 'hidden' : ''; }

  /* A centred card with a big tick or cross. Every success or error message
     the server sends (Session flash) arrives here instead of a thin banner
     at the top of the page that people scrolled past. */
  function resultPopup(items) {
    if (!items.length) return;
    var failed = items.some(function (i) { return i.type === 'error'; });
    var back = el('div', 'result-pop-backdrop');
    var card = el('div', 'result-pop ' + (failed ? 'is-failed' : 'is-success'));
    card.setAttribute('role', 'alertdialog');
    card.setAttribute('aria-modal', 'true');

    var icon = el('div', 'result-pop-icon', failed ? '✕' : '✓');
    icon.setAttribute('aria-hidden', 'true');
    var title = el('div', 'result-pop-title', failed ? 'Failed' : 'Successful');
    card.appendChild(icon);
    card.appendChild(title);

    items.forEach(function (i) {
      var p = el('p', 'result-pop-msg' + (i.type === 'error' && !failed ? '' : ''), i.text);
      if (failed && i.type === 'success') p.className += ' is-secondary';
      card.appendChild(p);
    });

    var ok = el('button', 'btn ' + (failed ? 'result-pop-btn-fail' : 'btn-primary') + ' result-pop-ok', 'OK');
    ok.type = 'button';
    card.appendChild(ok);
    back.appendChild(card);
    document.body.appendChild(back);
    lockScroll(true);
    ok.focus();

    function close() { back.remove(); lockScroll(false); }
    ok.addEventListener('click', close);
    back.addEventListener('click', function (e) { if (e.target === back) close(); });
    document.addEventListener('keydown', function esc(e) {
      if (e.key === 'Escape' || e.key === 'Enter') { close(); document.removeEventListener('keydown', esc); }
    });
  }

  function flashesToPopup() {
    var items = [];
    document.querySelectorAll('.flash').forEach(function (f) {
      if (f.closest('[data-no-popup]')) return;
      var text = f.textContent.trim();
      if (!text) return;
      items.push({ type: f.classList.contains('flash-error') ? 'error' : 'success', text: text });
      f.hidden = true;
      f.style.display = 'none';
    });
    resultPopup(items);
  }

  /* "Gusto mo na bang magreklamo?" — once, right after a resident logs in. */
  function askToFile() {
    var marker = document.querySelector('[data-ask-file]');
    if (!marker) return;
    var back = el('div', 'result-pop-backdrop');
    var card = el('div', 'result-pop is-ask');
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    card.appendChild(el('div', 'result-pop-icon', '?'));
    card.appendChild(el('div', 'result-pop-title', marker.getAttribute('data-question')));
    card.appendChild(el('p', 'result-pop-msg', marker.getAttribute('data-sub')));
    var row = el('div', 'result-pop-row');
    var no  = el('button', 'btn btn-secondary', marker.getAttribute('data-no'));
    var yes = el('a', 'btn btn-primary', marker.getAttribute('data-yes'));
    no.type = 'button';
    yes.href = marker.getAttribute('data-href');
    row.appendChild(no); row.appendChild(yes);
    card.appendChild(row);
    back.appendChild(card);
    document.body.appendChild(back);
    lockScroll(true);
    yes.focus();
    function close() { back.remove(); lockScroll(false); }
    no.addEventListener('click', close);
    back.addEventListener('click', function (e) { if (e.target === back) close(); });
  }

  /* Generic panel pop-ups: [data-popup-open="x"] opens [data-popup="x"]. */
  function panels() {
    document.querySelectorAll('[data-popup-open]').forEach(function (btn) {
      var panel = document.querySelector('[data-popup="' + btn.getAttribute('data-popup-open') + '"]');
      if (!panel) return;
      function close() { panel.hidden = true; lockScroll(false); btn.focus(); }
      btn.addEventListener('click', function () { panel.hidden = false; lockScroll(true); });
      panel.addEventListener('click', function (e) { if (e.target === panel) close(); });
      panel.querySelectorAll('[data-popup-close]').forEach(function (c) { c.addEventListener('click', close); });
      document.addEventListener('keydown', function (e) {
        // Leave Escape to an open photo viewer first.
        var lb = document.querySelector('.lightbox:not([hidden])');
        if (e.key === 'Escape' && !panel.hidden && !lb) close();
      });
    });
  }

  function init() { panels(); flashesToPopup(); askToFile(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();

/* ── Forgot-password modal: email → code → new password ─────────────────── */
(function () {
  'use strict';
  var root = document.querySelector('[data-fp]');
  if (!root) return;

  var steps  = root.querySelectorAll('[data-fp-step]');
  var dots   = root.querySelectorAll('[data-fp-dot]');
  var alertB = root.querySelector('[data-fp-alert]');
  var email  = '';

  function $(sel) { return root.querySelector(sel); }
  function show(n) {
    steps.forEach(function (s) { s.hidden = s.getAttribute('data-fp-step') !== String(n); });
    dots.forEach(function (d) {
      var k = +d.getAttribute('data-fp-dot');
      d.classList.toggle('is-on', k <= n);
      d.classList.toggle('is-done', k < n || n === 4);
    });
    msg('');
    var f = root.querySelector('[data-fp-step="' + n + '"] input:not([type=hidden])');
    if (f) setTimeout(function () { f.focus(); }, 30);
  }
  function msg(text, kind) {
    alertB.textContent = text || '';
    alertB.hidden = !text;
    alertB.className = 'fp-alert' + (kind === 'ok' ? ' is-ok' : '');
  }
  function busy(form, on) {
    form.querySelectorAll('button').forEach(function (b) { b.disabled = on; });
    form.classList.toggle('is-busy', on);
  }
  function post(url, data) {
    var fd = new FormData();
    fd.append('csrf', root.getAttribute('data-csrf'));
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' } })
      .then(function (r) {
        return r.text().then(function (t) {
          try { return JSON.parse(t); }
          catch (e) {
            return { ok: false, error: r.status === 419
              ? bL('Nag-expire ang session. I-refresh po ang page at subukan muli.', 'The session has expired. Please refresh the page and try again.')
              : bL('May problema sa server. Subukan po muli.', 'There is a problem with the server. Please try again.') };
          }
        });
      })
      .catch(function () { return { ok: false, error: bL('Walang koneksyon. Subukan po muli.', 'No connection. Please try again.') }; });
  }

  function open() {
    var loginEmail = document.getElementById('email');
    if (loginEmail && loginEmail.value && !$('#fp-email').value) $('#fp-email').value = loginEmail.value;
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    show(1);
  }
  function close() {
    root.hidden = true;
    document.body.style.overflow = '';
  }

  document.querySelectorAll('[data-fp-open]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); open(); });
  });
  root.querySelectorAll('[data-fp-close]').forEach(function (b) { b.addEventListener('click', close); });
  root.addEventListener('click', function (e) { if (e.target === root) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !root.hidden) close(); });

  // 1 · send the code
  function sendCode(form) {
    var v = $('#fp-email').value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { msg(bL('Ilagay po ang wastong email address.', 'Please enter a valid email address.')); return; }
    busy(form, true);
    post(root.getAttribute('data-url-send'), { email: v }).then(function (r) {
      busy(form, false);
      if (!r.ok) {
        msg(r.error);
        // Not registered: offer Sign Up right there, and mark the field.
        var su = root.querySelector('[data-fp-signup]');
        if (su) su.hidden = r.code !== 'not_registered';
        $('#fp-email').classList.toggle('is-invalid', r.code === 'not_registered');
        return;
      }
      var su2 = root.querySelector('[data-fp-signup]'); if (su2) su2.hidden = true;
      $('#fp-email').classList.remove('is-invalid');
      email = v;
      $('[data-fp-sent]').textContent = r.message;
      $('#fp-code').value = '';
      $('[data-fp-verified]').hidden = true;
      $('[data-fp-tochange]').hidden = true;
      $('[data-fp-verify]').hidden = false;
      $('[data-fp-codelinks]').hidden = false;
      $('#fp-code').readOnly = false;
      show(2);
    });
  }
  $('[data-fp-step="1"]').addEventListener('submit', function (e) { e.preventDefault(); sendCode(this); });

  // 2 · check the code
  var codeIn = $('#fp-code');
  codeIn.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });
  $('[data-fp-step="2"]').addEventListener('submit', function (e) {
    e.preventDefault();
    if ($('[data-fp-verify]').hidden) return;          // already verified
    var form = this;
    if (codeIn.value.length !== 6) { msg(bL('Ilagay ang 6-digit code na ipinadala sa inyong email.', 'Enter the 6-digit code sent to your email.')); return; }
    busy(form, true);
    post(root.getAttribute('data-url-verify'), { email: email, code: codeIn.value }).then(function (r) {
      busy(form, false);
      if (!r.ok) { msg(r.error); codeIn.select(); return; }
      msg('');
      codeIn.readOnly = true;
      $('[data-fp-verified]').hidden = false;          // the green "Code verified" indicator
      $('[data-fp-verify]').hidden = true;
      $('[data-fp-codelinks]').hidden = true;
      $('[data-fp-tochange]').hidden = false;          // "Change the password"
      $('[data-fp-tochange]').focus();
    });
  });
  $('[data-fp-tochange]').addEventListener('click', function () { show(3); });
  $('[data-fp-back]').addEventListener('click', function () { show(1); });
  $('[data-fp-resend]').addEventListener('click', function () {
    $('#fp-email').value = email;
    var form = $('[data-fp-step="2"]');
    busy(form, true);
    post(root.getAttribute('data-url-send'), { email: email }).then(function (r) {
      busy(form, false);
      msg(r.ok ? bL('Nagpadala kami ng bagong code. Ang lumang code ay hindi na gagana.', 'We sent a new code. The old code will no longer work.') : r.error, r.ok ? 'ok' : '');
      codeIn.value = '';
    });
  });

  // 3 · new password, with the same rules the server checks
  var p1 = $('#fp-pass'), p2 = $('#fp-pass2');
  var min = +(root.querySelector('[data-rule="len"]').getAttribute('data-min') || 9);
  var tests = {
    len:    function (v) { return v.length >= min; },
    letter: function (v) { return /\p{L}/u.test(v); },
    digit:  function (v) { return /\d/.test(v); },
    symbol: function (v) { return /[^\p{L}\d\s]/u.test(v); }
  };
  function check() {
    var all = true;
    Object.keys(tests).forEach(function (k) {
      var ok = tests[k](p1.value);
      root.querySelector('[data-rule="' + k + '"]').classList.toggle('is-ok', ok);
      all = all && ok;
    });
    var m = $('[data-fp-match]');
    if (!p2.value) { m.textContent = ''; m.className = 'fp-match'; }
    else if (p1.value === p2.value) { m.textContent = bL('✓ Magkatugma ang password', '✓ The passwords match'); m.className = 'fp-match is-ok'; }
    else { m.textContent = bL('✕ Hindi magkatugma', '✕ They do not match'); m.className = 'fp-match is-bad'; }
    return all && p1.value === p2.value;
  }
  p1.addEventListener('input', check);
  p2.addEventListener('input', check);
  root.querySelectorAll('[data-fp-eye]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = document.getElementById(b.getAttribute('data-fp-eye'));
      var showIt = i.type === 'password';
      i.type = showIt ? 'text' : 'password';
      b.textContent = showIt ? (b.getAttribute('data-hide') || 'Hide') : (b.getAttribute('data-show') || 'Show');
    });
  });
  $('[data-fp-step="3"]').addEventListener('submit', function (e) {
    e.preventDefault();
    var form = this;
    if (!check()) {
      msg(p1.value !== p2.value ? bL('Hindi magkatugma ang dalawang password.', 'The two passwords do not match.')
                                : bL('Hindi pa natutugunan ng password ang lahat ng kailangan sa ibaba.', 'The password does not yet meet all the requirements below.'));
      return;
    }
    busy(form, true);
    post(root.getAttribute('data-url-password'), { password: p1.value, confirm_password: p2.value }).then(function (r) {
      busy(form, false);
      if (!r.ok) {
        msg(r.error);
        if (r.restart) setTimeout(function () { show(1); msg(r.error); }, 1200);
        return;
      }
      p1.value = p2.value = '';
      show(4);
      var le = document.getElementById('email');
      if (le && r.email) le.value = r.email;
    });
  });
  $('[data-fp-login]').addEventListener('click', function () {
    close();
    var pw = document.getElementById('password');
    if (pw) pw.focus();
  });

  if (root.hasAttribute('data-fp-autoopen')) open();
})();

/* ── Install BARCOM as an app ────────────────────────────────────────────
   Android / desktop Chrome & Edge: an "Install BARCOM app" button, shown
   only when the browser says the app can be installed.
   iPhone / iPad Safari has no install prompt, so a one-line tip explains
   Share -> Add to Home Screen. Both stay hidden once installed or dismissed. */
(function () {
  'use strict';
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  if (standalone) return;

  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  var lm = document.querySelector('meta[name="barcom-lang"]');
  var tl = !lm || lm.getAttribute('content') !== 'en';     // the EN | TG switch

  function bar(html, key, withInstall) {
    var b = document.createElement('div');
    b.className = 'pwa-bar';
    b.setAttribute('role', 'region');
    b.setAttribute('aria-label', 'Install BARCOM');
    b.innerHTML = '<img src="' + (document.querySelector('link[rel="apple-touch-icon"]') || {}).href + '" alt="">'
      + '<span class="pwa-bar-text">' + html + '</span>'
      + (withInstall ? '<button type="button" class="btn btn-primary pwa-bar-install">' + (tl ? 'I-install' : 'Install') + '</button>' : '')
      + '<button type="button" class="pwa-bar-x" aria-label="Close">&times;</button>';
    document.body.appendChild(b);
    b.querySelector('.pwa-bar-x').addEventListener('click', function () { b.remove(); set(key, '1'); });
    return b;
  }

  var deferred = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    if (get('barcom_pwa_dismissed') || document.querySelector('.pwa-bar')) return;
    var b = bar('<strong>BARCOM app</strong><br>' + (tl ? 'I-install sa phone o computer para mas mabilis buksan.'
                                                       : 'Install it on your phone or computer for quicker access.'),
                'barcom_pwa_dismissed', true);
    b.querySelector('.pwa-bar-install').addEventListener('click', function () {
      if (!deferred) return;
      deferred.prompt();
      deferred.userChoice.finally(function () { deferred = null; b.remove(); });
    });
  });
  window.addEventListener('appinstalled', function () {
    var b = document.querySelector('.pwa-bar'); if (b) b.remove();
  });

  var ua = navigator.userAgent;
  var ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var safari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS/.test(ua);
  if (ios && safari && !get('barcom_ios_tip')) {
    window.addEventListener('load', function () {
      bar('<strong>' + (tl ? 'I-install ang BARCOM' : 'Install BARCOM') + '</strong><br>'
          + (tl ? 'Pindutin ang <b>Share</b> &#x2191; at piliin ang <b>Add to Home Screen</b>.'
                : 'Tap <b>Share</b> &#x2191; then <b>Add to Home Screen</b>.'),
          'barcom_ios_tip', false);
    });
  }
})();

/* ── Case type follows the category in the action pop-ups ──────────────────
   The list under "Recategorize" shows the chosen category's case types.
   Moving to another category starts at "Automatic" — the old type belonged
   to the old category. */
(function () {
  'use strict';
  document.querySelectorAll('[data-rc-type]').forEach(function (box) {
    var form = box.closest('form');
    var cat  = form && form.querySelector('select[name="category_id"]');
    var sel  = box.querySelector('select[name="case_class"]');
    if (!cat || !sel) return;
    var classes = {};
    try { classes = JSON.parse(box.getAttribute('data-classes') || '{}'); } catch (e) {}
    var initialCat = cat.value;
    var initialHtml = sel.innerHTML;
    cat.addEventListener('change', function () {
      if (cat.value === initialCat) { sel.innerHTML = initialHtml; sel.value = sel.getAttribute('data-initial') || ''; return; }
      sel.innerHTML = '';
      var o = document.createElement('option'); o.value = ''; o.textContent = box.getAttribute('data-auto-label'); sel.appendChild(o);
      (classes[cat.value] || []).forEach(function (n) {
        var x = document.createElement('option'); x.value = n; x.textContent = n; sel.appendChild(x);
      });
      sel.value = '';
    });
  });
})();

/* ── Change-email modal: emails → code (sent to the new email) → done ────── */
(function () {
  'use strict';
  var root = document.querySelector('[data-ce]');
  if (!root) return;
  var steps = root.querySelectorAll('[data-ce-step]');
  var dots  = root.querySelectorAll('[data-ce-dot]');
  var alertB = root.querySelector('[data-ce-alert]');
  var last = null;                         // the three emails, for Resend
  function $(s) { return root.querySelector(s); }
  function msg(text, kind) {
    alertB.textContent = text || ''; alertB.hidden = !text;
    alertB.className = 'fp-alert' + (kind === 'ok' ? ' is-ok' : '');
  }
  function show(n) {
    steps.forEach(function (s) { s.hidden = s.getAttribute('data-ce-step') !== String(n); });
    dots.forEach(function (d) {
      var k = +d.getAttribute('data-ce-dot');
      d.classList.toggle('is-on', k <= n); d.classList.toggle('is-done', k < n || n === 3);
    });
    msg('');
    var f = root.querySelector('[data-ce-step="' + n + '"] input');
    if (f) setTimeout(function () { f.focus(); }, 30);
  }
  function busy(form, on) { form.querySelectorAll('button').forEach(function (b) { b.disabled = on; }); }
  function post(url, data) {
    var fd = new FormData();
    fd.append('csrf', root.getAttribute('data-csrf'));
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.text().then(function (t) {
        try { return JSON.parse(t); }
        catch (e) { return { ok: false, error: bL('May problema sa server. Subukan po muli.', 'There is a problem with the server. Please try again.') }; }
      }); })
      .catch(function () { return { ok: false, error: bL('Walang koneksyon. Subukan po muli.', 'No connection. Please try again.') }; });
  }
  var changed = false;
  function open() { root.hidden = false; document.body.style.overflow = 'hidden'; show(1); }
  function close() { root.hidden = true; document.body.style.overflow = ''; if (changed) window.location.reload(); }
  document.querySelectorAll('[data-ce-open]').forEach(function (b) { b.addEventListener('click', open); });
  root.querySelectorAll('[data-ce-close]').forEach(function (b) { b.addEventListener('click', close); });
  root.addEventListener('click', function (e) { if (e.target === root) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !root.hidden) close(); });

  var cur = $('#ce-current'), nw = $('#ce-new'), cf = $('#ce-confirm'), m = $('[data-ce-match]');
  function match() {
    if (!cf.value) { m.textContent = ''; m.className = 'fp-match'; return; }
    var ok = nw.value.trim().toLowerCase() === cf.value.trim().toLowerCase();
    m.textContent = ok ? bL('✓ Magkatugma ang email', '✓ The emails match') : bL('✕ Hindi magkatugma', '✕ They do not match');
    m.className = 'fp-match ' + (ok ? 'is-ok' : 'is-bad');
  }
  nw.addEventListener('input', match); cf.addEventListener('input', match);
  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  function send(form, data, resend) {
    busy(form, true);
    post(root.getAttribute('data-url-send'), data).then(function (r) {
      busy(form, false);
      [cur, nw, cf].forEach(function (i) { i.classList.remove('is-invalid'); });
      if (!r.ok) {
        msg(r.error);
        var bad = { current: cur, 'new': nw, confirm: cf }[r.field];
        if (bad && !resend) { bad.classList.add('is-invalid'); bad.focus(); }
        return;
      }
      last = data;
      $('[data-ce-sent]').textContent = r.message;
      $('#ce-code').value = '';
      if (resend) msg(bL('Nagpadala kami ng bagong code. Ang lumang code ay hindi na gagana.', 'We sent a new code. The old code will no longer work.'), 'ok');
      else show(2);
    });
  }
  $('[data-ce-step="1"]').addEventListener('submit', function (e) {
    e.preventDefault();
    if (!EMAIL.test(cur.value.trim())) { msg(bL('Ilagay po ang inyong kasalukuyang email.', 'Please enter your current email.')); cur.focus(); return; }
    if (!EMAIL.test(nw.value.trim())) { msg(bL('Ilagay po ang wastong bagong email address.', 'Please enter a valid new email address.')); nw.focus(); return; }
    if (nw.value.trim().toLowerCase() !== cf.value.trim().toLowerCase()) { msg(bL('Hindi magkatugma ang bagong email at ang kumpirmasyon.', 'The new email and its confirmation do not match.')); cf.focus(); return; }
    send(this, { current_email: cur.value.trim(), new_email: nw.value.trim(), confirm_email: cf.value.trim() }, false);
  });

  var code = $('#ce-code');
  code.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });
  $('[data-ce-step="2"]').addEventListener('submit', function (e) {
    e.preventDefault();
    var form = this;
    if (code.value.length !== 6) { msg(bL('Ilagay ang 6-digit code na ipinadala sa bagong email.', 'Enter the 6-digit code sent to the new email.')); return; }
    busy(form, true);
    post(root.getAttribute('data-url-verify'), { code: code.value }).then(function (r) {
      busy(form, false);
      if (!r.ok) {
        msg(r.error); code.select();
        if (r.restart) setTimeout(function () { show(1); msg(r.error); }, 1400);
        return;
      }
      changed = true;
      $('[data-ce-done]').textContent = r.message;
      show(3);
    });
  });
  $('[data-ce-resend]').addEventListener('click', function () { if (last) send($('[data-ce-step="2"]'), last, true); });
  $('[data-ce-back]').addEventListener('click', function () { show(1); });
  $('[data-ce-finish]').addEventListener('click', close);
})();

/* ── Phone notifications (Web Push) ──────────────────────────────────────
   Settings → Phone notifications: Turn on / Send test / Turn off. After
   login a one-time card also offers to turn it on. The phone registers with
   its own browser push service; BARCOM stores only that address and the
   phone's public keys. */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="barcom-push"]');
  var box  = document.querySelector('[data-push-box]');
  var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }

  function keyBytes(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4);
    var raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }
  function post(url, data) {
    var fd = new FormData();
    fd.append('csrf', meta.getAttribute('data-csrf'));
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, error: bL('Walang koneksyon. Subukan po muli.', 'No connection. Please try again.') }; });
  }
  function ready() {
    // The service worker registers on https only; give up after a while.
    return Promise.race([navigator.serviceWorker.ready,
      new Promise(function (_, no) { setTimeout(function () { no(new Error('no-sw')); }, 6000); })]);
  }
  function currentSub() { return ready().then(function (reg) { return reg.pushManager.getSubscription(); }); }

  function turnOn() {
    return Notification.requestPermission().then(function (perm) {
      if (perm !== 'granted') throw new Error('denied');
      return ready();
    }).then(function (reg) {
      return reg.pushManager.getSubscription().then(function (s) {
        return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(meta.content) });
      });
    }).then(function (sub) {
      return post(meta.getAttribute('data-sub'), { subscription: JSON.stringify(sub) });
    });
  }

  // ── Settings box ──
  if (box) {
    var status = box.querySelector('[data-push-status]');
    var bOn = box.querySelector('[data-push-on]'), bOff = box.querySelector('[data-push-off]'), bTest = box.querySelector('[data-push-test]');
    var say = function (text, tone) { status.textContent = text; status.className = 'push-status' + (tone ? ' is-' + tone : ''); };
    var show = function (on, off, test) { bOn.hidden = !on; bOff.hidden = !off; bTest.hidden = !test; };

    var refresh = function () {
      if (!meta) { say(bL('Hindi pa available ang phone notifications sa server na ito.', 'Phone notifications are not available on this server yet.'), 'bad'); show(0, 0, 0); return; }
      if (!supported) {
        say(bL('Hindi sinusuportahan ng browser na ito.', 'This browser does not support it.'), 'bad'); show(0, 0, 0);
        if (isIOS && !standalone) box.querySelector('[data-push-ios]').hidden = false;
        return;
      }
      if (Notification.permission === 'denied') {
        say(bL('Naka-block ang notifications para sa BARCOM. Payagan ito sa settings ng browser, saka i-refresh.',
               'Notifications are blocked for BARCOM. Allow them in the browser settings, then refresh.'), 'bad');
        show(0, 0, 0); return;
      }
      currentSub().then(function (sub) {
        if (sub && Notification.permission === 'granted') {
          // Make sure the server knows this device (e.g. after a reinstall).
          post(meta.getAttribute('data-sub'), { subscription: JSON.stringify(sub) });
          say(bL('Naka-on sa device na ito.', 'On for this device.'), 'on'); show(0, 1, 1);
        } else {
          say(bL('Naka-off sa device na ito.', 'Off for this device.')); show(1, 0, 0);
        }
      }).catch(function () {
        say(bL('Hindi pa handa ang app sa device na ito (kailangan ng https). I-refresh ang page.',
               'The app is not ready on this device yet (https is needed). Refresh the page.'), 'bad'); show(0, 0, 0);
      });
    };

    bOn.addEventListener('click', function () {
      bOn.disabled = true; say(bL('Hinihintay ang inyong pahintulot…', 'Waiting for your permission…'));
      turnOn().then(function (r) {
        bOn.disabled = false;
        if (!r || !r.ok) { say((r && r.error) || bL('Hindi ma-on.', 'Could not turn it on.'), 'bad'); return; }
        set('barcom_push_asked', '1'); refresh();
      }).catch(function (e) {
        bOn.disabled = false;
        if (e && e.message === 'denied') say(bL('Hindi pinayagan ang notifications.', 'Notifications were not allowed.'), 'bad');
        else say(bL('Hindi ma-on sa device na ito.', 'Could not turn it on for this device.'), 'bad');
      });
    });
    bOff.addEventListener('click', function () {
      bOff.disabled = true;
      currentSub().then(function (sub) {
        if (!sub) return null;
        var data = { subscription: JSON.stringify(sub) };
        return sub.unsubscribe().then(function () { return post(meta.getAttribute('data-unsub'), data); });
      }).finally(function () { bOff.disabled = false; refresh(); });
    });
    bTest.addEventListener('click', function () {
      bTest.disabled = true;
      post(meta.getAttribute('data-test'), {}).then(function (r) {
        bTest.disabled = false;
        if (r && r.ok) say(bL('Naipadala ang test. Dapat itong lumabas sa loob ng ilang segundo.', 'Test sent. It should appear within a few seconds.'), 'on');
        else say((r && r.error) || bL('Hindi naipadala ang test.', 'The test was not sent.'), 'bad');
      });
    });
    refresh();
  }

  // ── One-time offer after login (not on the Settings page itself) ──
  if (!box && meta && supported && Notification.permission === 'default' && !get('barcom_push_asked')
      && !document.querySelector('.pwa-bar')) {
    setTimeout(function () {
      if (document.querySelector('.pwa-bar') || document.querySelector('.dialog-backdrop:not([hidden])')) return;
      var b = document.createElement('div');
      b.className = 'pwa-bar';
      b.setAttribute('role', 'region');
      b.innerHTML = '<img src="' + ((document.querySelector('link[rel="apple-touch-icon"]') || {}).href || '') + '" alt="">'
        + '<span class="pwa-bar-text"><strong>' + bL('I-on ang phone notifications?', 'Turn on phone notifications?') + '</strong><br>'
        + bL('Aabisuhan kayo kapag may update sa kaso.', 'Get notified when a case is updated.') + '</span>'
        + '<button type="button" class="btn btn-primary pwa-bar-install">' + bL('I-on', 'Turn on') + '</button>'
        + '<button type="button" class="pwa-bar-x" aria-label="' + bL('Hindi muna', 'Not now') + '">&times;</button>';
      document.body.appendChild(b);
      b.querySelector('.pwa-bar-x').addEventListener('click', function () { b.remove(); set('barcom_push_asked', '1'); });
      b.querySelector('.pwa-bar-install').addEventListener('click', function () {
        set('barcom_push_asked', '1');
        turnOn().finally(function () { b.remove(); });
      });
    }, 2500);
  }
})();

/* ── Staff lists: search, category, sort and "Show more" ──────────────────
   [data-staff-list="key"] holds [data-staff-row] rows. When a matching
   [data-staff-tools="key"] block exists, its search box, category select and
   sort select narrow and order the rows in place; either way only the first
   `data-step` rows show, and "Show more" reveals the next batch. Without JS
   every row is visible, which is the safe failure. */
(function () {
  document.querySelectorAll('[data-staff-list]').forEach(function (list) {
    var key   = list.getAttribute('data-staff-list');
    var step  = parseInt(list.getAttribute('data-step'), 10) || 8;
    var rows  = Array.prototype.slice.call(list.querySelectorAll('[data-staff-row]'));
    var tools = document.querySelector('[data-staff-tools="' + key + '"]');
    var wrap  = document.querySelector('[data-staff-more-wrap="' + key + '"]');
    var more  = document.querySelector('[data-staff-more="' + key + '"]');
    var none  = list.querySelector('[data-staff-none]');
    var match = document.querySelector('[data-staff-matching]');
    var q     = tools && tools.querySelector('[data-staff-search]');
    var cat   = tools && tools.querySelector('[data-staff-cat]');
    var sort  = tools && tools.querySelector('[data-staff-sort]');
    var shown = step;
    if (!rows.length) return;

    function created(r) { return parseInt(r.getAttribute('data-created'), 10) || 0; }
    function attr(r, a) { return r.getAttribute(a) || ''; }

    function apply() {
      var term = q ? q.value.trim().toLowerCase() : '';
      var c    = cat ? cat.value : '';
      var hits = rows.filter(function (r) {
        if (term && attr(r, 'data-search').indexOf(term) === -1) return false;
        if (c === 'none') return attr(r, 'data-desks') === '||';
        if (c && attr(r, 'data-desks').indexOf('|' + c + '|') === -1) return false;
        return true;
      });

      if (sort) {
        var s = sort.value;
        hits.sort(function (a, b) {
          if (s === 'oldest') return created(a) - created(b);
          if (s === 'name')   return attr(a, 'data-name').localeCompare(attr(b, 'data-name'));
          if (s === 'category') {
            var x = attr(a, 'data-firstdesk'), y = attr(b, 'data-firstdesk');
            if (!x !== !y) return x ? -1 : 1;          // no desk goes last
            return x.localeCompare(y) || attr(a, 'data-name').localeCompare(attr(b, 'data-name'));
          }
          return created(b) - created(a);              // newest first
        });
        hits.forEach(function (r) { list.appendChild(r); });
        if (none) list.appendChild(none);
      }

      rows.forEach(function (r) { r.hidden = true; });
      hits.slice(0, shown).forEach(function (r) { r.hidden = false; });

      if (none) none.hidden = hits.length !== 0;
      if (match) {
        var filtering = term !== '' || c !== '';
        match.hidden = !filtering;
        match.textContent = bL(hits.length + ' sa ' + rows.length + ' ang tumutugma.',
                               hits.length + ' of ' + rows.length + ' match.');
      }
      var left = hits.length - shown;
      if (wrap) wrap.hidden = left <= 0;
      if (more && left > 0) {
        more.textContent = bL('Ipakita pa', 'Show more') + ' (' + left + ')';
      }
    }

    function reset() { shown = step; apply(); }
    if (q)    q.addEventListener('input', reset);
    if (cat)  cat.addEventListener('change', reset);
    if (sort) sort.addEventListener('change', reset);
    if (more) more.addEventListener('click', function () { shown += step; apply(); });
    apply();
  });
})();

/* ── Simple modals: [data-modal="name"] opened by [data-modal-open="name"] ── */
(function () {
  document.querySelectorAll('[data-modal]').forEach(function (backdrop) {
    var name   = backdrop.getAttribute('data-modal');
    var opener = null;
    function open(e) {
      opener = e && e.currentTarget || null;
      backdrop.hidden = false;
      document.body.style.overflow = 'hidden';
      var first = backdrop.querySelector('input:not([type=hidden]), select, textarea');
      if (first) setTimeout(function () { first.focus(); }, 30);
    }
    function close() {
      backdrop.hidden = true;
      document.body.style.overflow = '';
      if (opener) opener.focus();
    }
    document.querySelectorAll('[data-modal-open="' + name + '"]').forEach(function (b) {
      b.addEventListener('click', open);
    });
    /* No close on a stray tap outside: this holds a long form, and losing
       everything typed to a mis-tap is worse than one more press of Cancel. */
    backdrop.querySelectorAll('[data-modal-close]').forEach(function (b) { b.addEventListener('click', close); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !backdrop.hidden) close(); });
    if (backdrop.hasAttribute('data-modal-autoopen')) open();
  });
})();
