// Welcome Bihar - Smart PDS 2.0 (Bihar) Auto-Filler Content Script
(function () {
  const ROOT_ID = 'wb-spds-root';
  try {
    if (typeof window.__WB_SMARTPDS_CLEANUP__ === 'function') {
      window.__WB_SMARTPDS_CLEANUP__();
    }
  } catch (_) {}
  const staleRoot = document.getElementById(ROOT_ID);
  if (staleRoot) staleRoot.remove();
  window.__WB_SMARTPDS_LOADED__ = true;

  const SESSION_APP_KEY = 'wb_smartpds_active_app_v1';
  const SESSION_RC_KEY = 'wb_smartpds_rc_no_v1';
  const SESSION_SKIP_KEY = 'wb_smartpds_skipped_members_v1';
  const SESSION_STUCK_RETRY_KEY = 'wb_smartpds_stuck_retry_v1';
  const SESSION_FORCE_REFILL_KEY = 'wb_smartpds_force_refill_v1';
  const SESSION_LAST_MEMBER_IDX_KEY = 'wb_smartpds_last_member_idx_v1';
  const LOCAL_AUTOPILOT_KEY = 'wb_smartpds_autopilot_v1';

  let queue = [];
  let activeApp = null;
  let lastCapturedRcNo = '';
  let lastDuplicateUidError = null;
  let skippedMemberIndexes = new Set();
  let skippedMemberNotes = [];
  let autoPilotEnabled = true;
  let isStepRunning = false;

  let autoFilledHofKey = '';
  let autoHofTimer = null;
  let autoFilledAddressKey = '';
  let autoAddrTimer = null;
  let autoMemberTimer = null;
  let autoAddMemberTimer = null;
  let autoFilledAddMemberKey = '';
  let autoAttemptedMembers = new Set();
  let autoMemberNextKey = '';
  let autoFilledCommonKey = '';
  let autoCommonTimer = null;
  let autoSavedPreviewKey = '';
  let autoPreviewTimer = null;
  let autoStartedAppIds = new Set();
  let dashboardPollInterval = null;
  let isPollingDashboard = false;

  let lastProgressAt = Date.now();
  let lastProgressSig = '';
  let lastStatusForProgress = '';
  const MAX_STUCK_RELOADS = 2;

  try {
    const saved = sessionStorage.getItem(SESSION_APP_KEY);
    if (saved) activeApp = JSON.parse(saved);
    const savedRc = sessionStorage.getItem(SESSION_RC_KEY);
    if (savedRc) lastCapturedRcNo = savedRc;
    const savedSkip = sessionStorage.getItem(SESSION_SKIP_KEY);
    if (savedSkip) {
      const parsedSkip = JSON.parse(savedSkip);
      if (parsedSkip && Array.isArray(parsedSkip.indexes)) {
        skippedMemberIndexes = new Set(parsedSkip.indexes.map((n) => Number(n)));
      }
      if (parsedSkip && Array.isArray(parsedSkip.notes)) {
        skippedMemberNotes = parsedSkip.notes.filter(Boolean);
      }
    }
    const savedAuto = localStorage.getItem(LOCAL_AUTOPILOT_KEY);
    if (savedAuto !== null) autoPilotEnabled = savedAuto === '1';
  } catch (_) {}

  function markProgress() {
    lastProgressAt = Date.now();
  }

  function clearStuckRecoveryState() {
    try {
      sessionStorage.removeItem(SESSION_STUCK_RETRY_KEY);
      sessionStorage.removeItem(SESSION_FORCE_REFILL_KEY);
      sessionStorage.removeItem(SESSION_LAST_MEMBER_IDX_KEY);
    } catch (_) {}
  }

  function saveLastMemberIdx(appId, idx) {
    try {
      sessionStorage.setItem(SESSION_LAST_MEMBER_IDX_KEY, JSON.stringify({
        appId: String(appId),
        idx: Number(idx)
      }));
    } catch (_) {}
  }

  function getSavedLastMemberIdx(appId) {
    try {
      const raw = sessionStorage.getItem(SESSION_LAST_MEMBER_IDX_KEY);
      if (!raw) return -1;
      const obj = JSON.parse(raw);
      if (obj && String(obj.appId) === String(appId) && Number.isInteger(obj.idx)) {
        return obj.idx;
      }
    } catch (_) {}
    return -1;
  }

  function isForceRefillPending(sig) {
    if (!activeApp) return false;
    try {
      const raw = sessionStorage.getItem(SESSION_FORCE_REFILL_KEY);
      if (!raw) return false;
      const obj = JSON.parse(raw);
      if (!obj || String(obj.appId) !== String(activeApp.id)) return false;
      if (Date.now() - Number(obj.at || 0) > 90000) {
        sessionStorage.removeItem(SESSION_FORCE_REFILL_KEY);
        return false;
      }
      return !sig || obj.sig === sig;
    } catch (_) {
      return false;
    }
  }

  function consumeForceRefill() {
    try { sessionStorage.removeItem(SESSION_FORCE_REFILL_KEY); } catch (_) {}
  }

  function getStuckRetryCount(appId, sig) {
    try {
      const raw = sessionStorage.getItem(SESSION_STUCK_RETRY_KEY);
      if (!raw) return 0;
      const obj = JSON.parse(raw);
      if (obj && String(obj.appId) === String(appId) && obj.sig === sig) {
        return Number(obj.count || 0);
      }
    } catch (_) {}
    return 0;
  }

  function setStuckRetryCount(appId, sig, count) {
    try {
      sessionStorage.setItem(SESSION_STUCK_RETRY_KEY, JSON.stringify({
        appId: String(appId),
        sig,
        count: Number(count || 0)
      }));
    } catch (_) {}
  }

  function saveSkippedMembers() {
    try {
      sessionStorage.setItem(SESSION_SKIP_KEY, JSON.stringify({
        indexes: Array.from(skippedMemberIndexes),
        notes: skippedMemberNotes
      }));
    } catch (_) {}
  }

  function clearSkippedMembers() {
    skippedMemberIndexes = new Set();
    skippedMemberNotes = [];
    try { sessionStorage.removeItem(SESSION_SKIP_KEY); } catch (_) {}
  }

  function addSkippedMember(idx, note) {
    skippedMemberIndexes.add(Number(idx));
    if (note && !skippedMemberNotes.includes(note)) {
      skippedMemberNotes.push(note);
    }
    saveSkippedMembers();
  }

  function buildCompletionRemarks(defaultText = 'Auto-submitted via Smart PDS Auto-Pilot') {
    if (!skippedMemberNotes.length) return defaultText;
    return defaultText + ' | ' + skippedMemberNotes.join(' | ');
  }

  function setCapturedRcNo(rcNo) {
    const clean = String(rcNo || '').trim().toUpperCase();
    if (!clean) return;
    lastCapturedRcNo = clean;
    try { sessionStorage.setItem(SESSION_RC_KEY, clean); } catch (_) {}
    const rcInp = document.getElementById('wbRcNoInp');
    if (rcInp && rcInp.value !== clean) rcInp.value = clean;
  }

  function clearCapturedRcNo() {
    lastCapturedRcNo = '';
    try { sessionStorage.removeItem(SESSION_RC_KEY); } catch (_) {}
  }

  function setActiveApp(app) {
    activeApp = app || null;
    autoFilledHofKey = '';
    autoFilledAddressKey = '';
    autoFilledAddMemberKey = '';
    autoAttemptedMembers = new Set();
    autoMemberNextKey = '';
    autoFilledCommonKey = '';
    autoSavedPreviewKey = '';
    lastDuplicateUidError = null;
    lastProgressSig = '';
    markProgress();
    clearSkippedMembers();
    clearStuckRecoveryState();
    if (!activeApp) clearCapturedRcNo();
    try {
      if (activeApp) sessionStorage.setItem(SESSION_APP_KEY, JSON.stringify(activeApp));
      else sessionStorage.removeItem(SESSION_APP_KEY);
    } catch (_) {}
  }

  function setAutoPilot(enabled) {
    autoPilotEnabled = !!enabled;
    try { localStorage.setItem(LOCAL_AUTOPILOT_KEY, autoPilotEnabled ? '1' : '0'); } catch (_) {}
    updateAutoPilotUi();
    if (autoPilotEnabled) {
      autoStartedAppIds = new Set();
      setStatus('🤖 Auto-Pilot ON — watching for data...');
      triggerAllAutoChecks();
      pollDashboardForNewApp();
    } else {
      setStatus('⏸ Auto-Pilot paused (manual buttons still work)');
    }
  }

  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

  function safeSendMessage(payload, cb, timeoutMs = 8000) {
    let settled = false;
    const finish = (res) => {
      if (settled) return;
      settled = true;
      if (timer) clearTimeout(timer);
      if (typeof cb === 'function') cb(res);
    };
    const timer = timeoutMs > 0
      ? setTimeout(() => finish({ success: false, timeout: true, message: 'Extension busy — click Refresh' }), timeoutMs)
      : null;

    try {
      if (typeof chrome === 'undefined' || !chrome.runtime || !chrome.runtime.id) {
        finish({ success: false, invalidated: true, message: 'Extension reloaded — press F5 to refresh page.' });
        return;
      }
      chrome.runtime.sendMessage(payload, (res) => {
        const err = chrome.runtime && chrome.runtime.lastError;
        if (err) {
          const msg = err.message || 'Extension error';
          finish({
            success: false,
            invalidated: /invalidated/i.test(msg),
            message: /invalidated/i.test(msg) ? 'Extension reloaded — press F5 to refresh page.' : msg
          });
          return;
        }
        finish(res || { success: false, message: 'No response from background worker' });
      });
    } catch (e) {
      const msg = (e && e.message) ? e.message : 'Extension error';
      finish({
        success: false,
        invalidated: /invalidated/i.test(msg),
        message: /invalidated/i.test(msg) ? 'Extension reloaded — press F5 to refresh page.' : msg
      });
    }
  }

  function norm(s) {
    return String(s || '')
      .normalize('NFC')
      .toLowerCase()
      .replace(/न्त/g, 'ंत')
      .replace(/ती/g, 'ति')
      .replace(/[*:\u2019'`().,/\-?]/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function insideWidget(el) {
    const root = document.getElementById(ROOT_ID);
    return !!(root && el && root.contains(el));
  }

  function isVisible(el) {
    if (!el || insideWidget(el)) return false;
    const style = window.getComputedStyle(el);
    if (style.display === 'none' || style.visibility === 'hidden') return false;
    return true;
  }

  // React / Angular / Vanilla safe native value setter
  function setNativeValue(el, value) {
    if (!el) return false;
    const tag = el.tagName;
    const proto = tag === 'SELECT'
      ? window.HTMLSelectElement.prototype
      : tag === 'TEXTAREA'
        ? window.HTMLTextAreaElement.prototype
        : window.HTMLInputElement.prototype;
    try {
      const tracker = el._valueTracker;
      if (tracker && typeof tracker.setValue === 'function') {
        tracker.setValue('__wb_reset_' + Date.now());
      }
    } catch (_) {}
    const desc = Object.getOwnPropertyDescriptor(proto, 'value');
    if (desc && typeof desc.set === 'function') {
      desc.set.call(el, value);
    } else {
      el.value = value;
    }
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    el.dispatchEvent(new Event('blur', { bubbles: true }));
    return true;
  }

  function matchAnyPattern(text, patterns) {
    const t = norm(text);
    if (!t) return false;
    return patterns.some((p) => {
      const np = norm(p);
      return t === np || t.startsWith(np + ' ') || t.includes(np);
    });
  }

  function findControlsByLabel(patterns, selector = 'input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([type="file"]), select, textarea', includeDisabled = false) {
    const results = [];
    const seen = new Set();

    // 1. Check explicit <label> elements first
    const labels = Array.from(document.querySelectorAll('label, .form-label, [class*="label"]'))
      .filter((l) => !insideWidget(l) && l.textContent && l.textContent.trim().length < 120);

    for (const lbl of labels) {
      if (!matchAnyPattern(lbl.textContent, patterns)) continue;

      let ctrl = null;
      if (lbl.htmlFor) {
        const byId = document.getElementById(lbl.htmlFor);
        if (byId && !insideWidget(byId) && byId.matches(selector)) ctrl = byId;
      }
      if (!ctrl) {
        ctrl = lbl.querySelector(selector);
      }
      if (!ctrl && lbl.parentElement) {
        ctrl = lbl.parentElement.querySelector(selector);
      }
      if (!ctrl && lbl.parentElement && lbl.parentElement.parentElement) {
        const parent = lbl.parentElement.parentElement;
        if (parent.querySelectorAll(selector).length <= 2) {
          ctrl = parent.querySelector(selector);
        }
      }
      if (ctrl && !seen.has(ctrl) && !insideWidget(ctrl) && (includeDisabled || !ctrl.disabled)) {
        seen.add(ctrl);
        results.push(ctrl);
      }
    }

    // 2. Fallback: match by placeholder, aria-label, or name
    if (!results.length) {
      const all = Array.from(document.querySelectorAll(selector)).filter((c) => !insideWidget(c) && (includeDisabled || !c.disabled));
      for (const c of all) {
        const meta = [c.getAttribute('aria-label'), c.getAttribute('placeholder'), c.getAttribute('name'), c.id].join(' ');
        if (matchAnyPattern(meta, patterns) && !seen.has(c)) {
          seen.add(c);
          results.push(c);
        }
      }
    }

    return results;
  }

  function fillText(patterns, value, index = 0) {
    if (value === undefined || value === null || String(value).trim() === '') return false;
    const ctrls = findControlsByLabel(patterns, 'input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([type="file"]), textarea');
    const el = ctrls[index];
    if (!el || el.readOnly || el.disabled) return false;

    let v = String(value).trim();
    // Convert DD/MM/YYYY to YYYY-MM-DD if the portal uses native <input type="date">
    if (el.type === 'date' && /^\d{2}\/\d{2}\/\d{4}$/.test(v)) {
      const [dd, mm, yyyy] = v.split('/');
      v = `${yyyy}-${mm}-${dd}`;
    }
    el.focus();
    setNativeValue(el, v);
    return true;
  }

  function fillAadhaarField(aadhaarValue) {
    const clean = String(aadhaarValue || '').replace(/\D/g, '').slice(0, 12);
    if (!clean) return false;

    const sel = 'input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([type="file"])';
    let ctrls = findControlsByLabel(['Aadhaar Number', 'Aadhaar No', 'UID'], sel, true);
    if (!ctrls.length) {
      // Fallback: find any visible input whose name/id/placeholder hints aadhaar
      ctrls = Array.from(document.querySelectorAll(sel)).filter((el) => {
        if (insideWidget(el) || !isVisible(el)) return false;
        const meta = norm([el.name, el.id, el.placeholder, el.getAttribute('aria-label')].join(' '));
        return meta.includes('aadhaar') || meta.includes('aadhar') || meta.includes('uid');
      });
    }

    const el = ctrls[0];
    if (!el) return false;

    // Unlock if Smart PDS marked Aadhaar input disabled/readOnly (e.g. stale or pre-filled value)
    if (el.disabled || el.readOnly) {
      el.disabled = false;
      el.readOnly = false;
      el.removeAttribute('disabled');
      el.removeAttribute('readonly');
      el.removeAttribute('aria-disabled');
      el.style.pointerEvents = 'auto';
      el.style.backgroundColor = '#ffffff';
    }

    el.focus();
    setNativeValue(el, '');
    setNativeValue(el, clean);
    try {
      el.dispatchEvent(new InputEvent('input', { bubbles: true, composed: true, data: clean, inputType: 'insertText' }));
    } catch (_) {}
    el.dispatchEvent(new Event('change', { bubbles: true }));
    el.dispatchEvent(new Event('blur', { bubbles: true }));
    return true;
  }

  function selectOption(el, targetValue) {
    if (!el || el.tagName !== 'SELECT' || !targetValue) return false;
    const rawTarget = String(targetValue).normalize('NFC').trim();
    const want = norm(rawTarget);
    const opts = Array.from(el.options || []);
    let matched = opts.find((o) => norm(o.textContent) === want || norm(o.value) === want);
    if (!matched) {
      matched = opts.find((o) => norm(o.textContent).includes(want) || (want.includes(norm(o.textContent)) && norm(o.textContent).length >= 3));
    }
    // Fallback for numbered options like "5-पिछड़ा वर्ग" or "3-अत्यंत पिछड़ा वर्ग"
    if (!matched) {
      const numPrefix = rawTarget.match(/^(\d+)\s*-/);
      if (numPrefix) {
        const digit = numPrefix[1];
        matched = opts.find((o) => {
          const txt = String(o.textContent || '').trim();
          return txt.startsWith(digit + '-') || txt.startsWith(digit + ' ') || String(o.value || '').trim() === digit;
        });
      }
    }
    if (!matched) return false;
    el.focus();
    el.selectedIndex = opts.indexOf(matched);
    setNativeValue(el, matched.value);
    el.blur();
    return true;
  }

  function findCasteSelect() {
    const byLabel = findControlsByLabel(['Caste Category Type', 'Caste Category'], 'select');
    if (byLabel[0]) return byLabel[0];
    // Direct fallback: find any <select> containing Hindi caste options
    const allSelects = Array.from(document.querySelectorAll('select')).filter((s) => !insideWidget(s) && !s.disabled);
    return allSelects.find((s) => {
      const txt = norm(Array.from(s.options || []).map((o) => o.textContent).join(' '));
      return txt.includes('अनुसूचित') || txt.includes('पिछड़ा') || txt.includes('सामान्य');
    }) || null;
  }

  async function fillCasteCategory(casteValue) {
    if (!casteValue) return false;
    const start = Date.now();
    while (Date.now() - start < 5000) {
      const sel = findCasteSelect();
      if (sel && sel.options && sel.options.length > 1) {
        if (selectOption(sel, casteValue) && sel.selectedIndex > 0) {
          return true;
        }
      }
      await sleep(250);
    }
    return false;
  }

  const REL_ALIASES = {
    'husband': ['husband', 'pati', 'spouse'],
    'wife': ['wife', 'patni', 'spouse'],
    'son': ['son', 'putra', 'beta'],
    'daughter': ['daughter', 'putri', 'beti'],
    'father': ['father', 'pita'],
    'mother': ['mother', 'mata'],
    'brother': ['brother', 'bhai'],
    'sister': ['sister', 'behen', 'bahan'],
    'daughter in law': ['daughter in law', 'daughterinlaw', 'sons wife', 'son wife', 'bahu', 'putravadhu'],
    'son in law': ['son in law', 'soninlaw', 'daughters husband', 'daughter husband', 'damad'],
    'grandson': ['grandson', 'grand son', 'pota', 'nati', 'sons son', 'daughters son'],
    'granddaughter': ['granddaughter', 'grand daughter', 'poti', 'natin', 'sons daughter', 'daughters daughter'],
    'father in law': ['father in law', 'fatherinlaw', 'sasur'],
    'mother in law': ['mother in law', 'motherinlaw', 'saas'],
    'brother in law': ['brother in law', 'brotherinlaw'],
    'sister in law': ['sister in law', 'sisterinlaw'],
    'nephew': ['nephew', 'bhatija', 'bhanja'],
    'niece': ['niece', 'bhatiji', 'bhanji'],
    'uncle': ['uncle', 'chacha', 'mama'],
    'aunt': ['aunt', 'chachi', 'mami', 'bua', 'mausi'],
    'other': ['other', 'others', 'any other', 'anya']
  };

  function findRelationshipSelect() {
    const byLabel = findControlsByLabel(['Relationship with HOF', 'Relation with HOF', 'Relationship', 'Relation'], 'select');
    if (byLabel[0]) return byLabel[0];
    const allSelects = Array.from(document.querySelectorAll('select')).filter((s) => !insideWidget(s) && isVisible(s));
    return allSelects.find((s) => {
      const txt = norm(Array.from(s.options || []).map((o) => o.textContent).join(' '));
      return (txt.includes('husband') || txt.includes('wife')) && (txt.includes('son') || txt.includes('daughter'));
    }) || null;
  }

  function matchRelationshipOption(opts, targetValue) {
    const wantNorm = norm(targetValue);
    const wantNoSpace = wantNorm.replace(/\s+/g, '');
    if (!wantNorm) return null;

    const candidates = new Set([wantNorm, wantNoSpace]);
    const aliasList = REL_ALIASES[wantNorm] || REL_ALIASES[wantNoSpace] || [];
    aliasList.forEach((a) => {
      const n = norm(a);
      if (n) {
        candidates.add(n);
        candidates.add(n.replace(/\s+/g, ''));
      }
    });

    const wantHasGrand = wantNorm.includes('grand') || wantNoSpace.includes('grand');
    const wantHasInLaw = wantNorm.includes('in law') || wantNoSpace.includes('inlaw');

    const parseOpt = (o) => {
      const raw = String(o.textContent || '').normalize('NFC').trim();
      // Strip leading code like "01-" or "2 - " and trailing Hindi in parentheses "(पुत्र)"
      const stripped = raw.replace(/^\d+\s*[-.:]\s*/, '').replace(/\([^)]*\)/g, '').trim();
      const cleanNorm = norm(stripped);
      const fullNorm = norm(raw);
      const valNorm = norm(o.value || '');
      return {
        opt: o,
        cleanNorm,
        cleanNoSpace: cleanNorm.replace(/\s+/g, ''),
        fullNorm,
        fullNoSpace: fullNorm.replace(/\s+/g, ''),
        valNorm
      };
    };

    const parsed = opts
      .filter((o, i) => !(i === 0 && (!o.value || norm(o.textContent) === 'select' || norm(o.textContent).startsWith('select '))))
      .map(parseOpt);

    // Pass 1: Strict exact match (clean, spaceless, full, or value)
    for (const p of parsed) {
      if (candidates.has(p.cleanNorm) || candidates.has(p.cleanNoSpace) || candidates.has(p.fullNorm) || candidates.has(p.fullNoSpace) || candidates.has(p.valNorm)) {
        return p.opt;
      }
    }

    // Pass 2: Whole-word token match while guarding against GRAND / IN-LAW collisions
    for (const p of parsed) {
      const optHasGrand = p.fullNorm.includes('grand') || p.fullNoSpace.includes('grand');
      const optHasInLaw = p.fullNorm.includes('in law') || p.fullNoSpace.includes('inlaw');
      if (optHasGrand !== wantHasGrand) continue;
      if (optHasInLaw !== wantHasInLaw) continue;
      for (const c of candidates) {
        if (c.length < 3) continue;
        const escC = c.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (new RegExp(`(?:^|\\s)${escC}(?:$|\\s)`).test(p.fullNorm)) {
          return p.opt;
        }
      }
    }

    return null;
  }

  async function fillRelationship(relValue, timeoutMs = 4500) {
    if (!relValue) return false;
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const sel = findRelationshipSelect();
      if (sel && !sel.disabled && sel.options && sel.options.length > 1) {
        const opts = Array.from(sel.options);
        const hit = matchRelationshipOption(opts, relValue);
        if (hit) {
          sel.focus();
          sel.selectedIndex = opts.indexOf(hit);
          setNativeValue(sel, hit.value);
          sel.dispatchEvent(new Event('input', { bubbles: true }));
          sel.dispatchEvent(new Event('change', { bubbles: true }));
          sel.blur();
          if (sel.selectedIndex > 0) return true;
        }
      }
      await sleep(250);
    }
    return false;
  }

  function fillSelect(patterns, targetValue, index = 0) {
    if (!targetValue) return false;
    const ctrls = findControlsByLabel(patterns, 'select');
    const el = ctrls[index];
    if (!el || el.disabled) return false;
    return selectOption(el, targetValue);
  }

  async function waitAndFillSelect(patterns, targetValue, index = 0, timeoutMs = 7000) {
    if (!targetValue) return false;
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const ctrls = findControlsByLabel(patterns, 'select');
      const el = ctrls[index];
      if (el && !el.disabled && el.options && el.options.length > 1) {
        if (selectOption(el, targetValue)) return true;
      }
      await sleep(300);
    }
    return false;
  }

  function setRadioByLabel(patterns, yesOrNo) {
    const want = norm(yesOrNo || 'No');
    const candidates = Array.from(document.querySelectorAll('label, div, p, span'))
      .filter((el) => !insideWidget(el) && el.children.length <= 2 && el.textContent && el.textContent.trim().length < 130);

    for (const el of candidates) {
      if (!matchAnyPattern(el.textContent, patterns)) continue;
      let box = el.parentElement;
      for (let depth = 0; depth < 3 && box; depth++, box = box.parentElement) {
        const radios = Array.from(box.querySelectorAll('input[type="radio"]')).filter((r) => !insideWidget(r));
        if (radios.length >= 2 && radios.length <= 4) {
          for (const r of radios) {
            const rLbl = r.closest('label')?.textContent
              || document.querySelector(`label[for="${CSS.escape(r.id)}"]`)?.textContent
              || r.parentElement?.textContent
              || r.value;
            if (norm(rLbl) === want || norm(rLbl).includes(want)) {
              if (!r.checked) {
                r.click();
                r.dispatchEvent(new Event('change', { bubbles: true }));
              }
              return true;
            }
          }
        }
      }
    }
    return false;
  }

  function setCheckboxByLabel(patterns, checked = true) {
    const boxes = Array.from(document.querySelectorAll('input[type="checkbox"]')).filter((c) => !insideWidget(c) && !c.disabled);
    for (const cb of boxes) {
      const lblText = cb.closest('label')?.textContent
        || (cb.id ? document.querySelector(`label[for="${CSS.escape(cb.id)}"]`)?.textContent : '')
        || cb.parentElement?.textContent
        || '';
      if (matchAnyPattern(lblText, patterns)) {
        if (cb.checked !== checked) {
          cb.click();
          cb.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return true;
      }
    }
    return false;
  }

  let lastConsentClickAt = 0;

  function clickConsentCheckAndSave() {
    if (Date.now() - lastConsentClickAt < 1200) return false;
    const hasConsentHeading = /Consent for Authentication/i.test(document.body ? document.body.innerText : '');
    const btns = Array.from(document.querySelectorAll('button, [role="button"]'))
      .filter((b) => !insideWidget(b) && isVisible(b) && !b.disabled);
    for (const b of btns) {
      const t = norm(b.textContent);
      if (t === 'check and save' || t.includes('check and save') || (hasConsentHeading && t === 'check')) {
        lastConsentClickAt = Date.now();
        b.click();
        setStatus(`Auto-clicked "${b.textContent.trim()}" on Consent modal.`);
        return true;
      }
    }
    return false;
  }

  async function waitAndClickConsent(timeoutMs = 2000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      if (clickConsentCheckAndSave()) return true;
      await sleep(250);
    }
    return false;
  }

  let lastNfsaCloseAt = 0;

  function dismissNfsaHofPopup() {
    if (Date.now() - lastNfsaCloseAt < 800) return false;
    const text = getPageTextWithoutWidget();
    const isNfsaPopup = /National\s+Food\s+Security\s+Act\s+2013/i.test(text)
      || /eldest\s+woman\s+is\s+not\s+less\s+than\s+eighteen/i.test(text)
      || /To\s+change\s+the\s+HOF/i.test(text);
    if (!isNfsaPopup) return false;
    const closeBtn = findPageButton('close');
    if (closeBtn) {
      lastNfsaCloseAt = Date.now();
      closeBtn.click();
      setStatus('Auto-closed NFSA HOF warning popup.');
      return true;
    }
    return false;
  }

  let lastStayLoggedInAt = 0;

  function clickStayLoggedInPopup() {
    if (Date.now() - lastStayLoggedInAt < 1500) return false;
    const stayBtn = findPageButton('stay logged in')
      || findPageButton('keep me logged in')
      || findPageButton('continue session');
    if (stayBtn) {
      lastStayLoggedInAt = Date.now();
      stayBtn.click();
      setStatus('🔄 Auto-clicked "Stay Logged In" (session kept active)');
      return true;
    }
    const text = getPageTextWithoutWidget();
    if (/Session\s+Expiring/i.test(text) || /logged\s+out\s+due\s+to\s+inactivity/i.test(text)) {
      const btn = Array.from(document.querySelectorAll('button, [role="button"]'))
        .filter((b) => !insideWidget(b) && isVisible(b) && !b.disabled)
        .find((b) => {
          const t = norm(b.textContent);
          return t.includes('stay logged') || t.includes('continue') || t.includes('keep');
        });
      if (btn) {
        lastStayLoggedInAt = Date.now();
        btn.click();
        setStatus('🔄 Auto-clicked "Stay Logged In" (session kept active)');
        return true;
      }
    }
    return false;
  }

  function isAddressDetailsPage() {
    const text = document.body ? document.body.innerText : '';
    return text.includes('Present Residence Address') && text.includes('Permanent Residence Address');
  }

  function isAddressFormEmpty() {
    const pinInputs = findControlsByLabel(['PIN Code'], 'input[type="text"], input:not([type])');
    const poInputs = findControlsByLabel(['Post Office'], 'input[type="text"], input:not([type])');
    const pinEmpty = !pinInputs[0] || !String(pinInputs[0].value || '').trim();
    const poEmpty = !poInputs[0] || !String(poInputs[0].value || '').trim();
    return pinEmpty && poEmpty;
  }

  function scheduleAutoFillAddress() {
    if (!autoPilotEnabled || !activeApp || isStepRunning) return;
    if (!isAddressDetailsPage()) return;
    const addrKey = `${activeApp.id}:${detectSmartPdsAppNo() || 'new'}`;
    if (autoFilledAddressKey === addrKey) return;
    const forceRefill = isForceRefillPending('address');
    if (!isAddressFormEmpty() && !forceRefill) return;

    if (autoAddrTimer) clearTimeout(autoAddrTimer);
    autoAddrTimer = setTimeout(async () => {
      autoAddrTimer = null;
      if (!autoPilotEnabled || !activeApp || isStepRunning) return;
      const forceNow = isForceRefillPending('address');
      if (!isAddressDetailsPage() || (!isAddressFormEmpty() && !forceNow)) return;
      const keyNow = `${activeApp.id}:${detectSmartPdsAppNo() || 'new'}`;
      if (autoFilledAddressKey === keyNow) return;
      autoFilledAddressKey = keyNow;
      if (forceNow) consumeForceRefill();
      setStatus(forceNow ? '🔄 Refreshed! Re-filling Address Details...' : 'Address Details detected! Auto-filling...');
      await fillStep2Address(activeApp);
    }, 800);
  }

  function isMemberListPage() {
    const text = document.body ? document.body.innerText : '';
    return text.includes('Member List')
      && text.includes('Add Additional Member')
      && !text.includes('Add New Member');
  }

  function isAddMemberFormPage() {
    const text = document.body ? document.body.innerText : '';
    return text.includes('Add New Member') && text.includes('Relationship');
  }

  function findAddAdditionalMemberEl() {
    const candidates = Array.from(document.querySelectorAll('button, a, [role="button"], div, span, p'))
      .filter((el) => !insideWidget(el) && isVisible(el) && el.textContent && norm(el.textContent) === 'add additional member');
    if (candidates.length) {
      const exactBtn = candidates.find((el) => el.tagName === 'BUTTON' || el.tagName === 'A' || el.getAttribute('role') === 'button');
      if (exactBtn) return exactBtn;
      const leaf = candidates[candidates.length - 1];
      return leaf.closest('button, a, [role="button"]') || leaf.parentElement || leaf;
    }
    return Array.from(document.querySelectorAll('button, a, [role="button"], div, span'))
      .filter((el) => !insideWidget(el) && isVisible(el) && el.children.length <= 3)
      .find((el) => norm(el.textContent).includes('add additional member')) || null;
  }

  function getMemberTableText() {
    const tables = Array.from(document.querySelectorAll('table, [role="table"]')).filter((t) => !insideWidget(t));
    if (tables.length) return norm(tables.map((t) => t.innerText || '').join(' '));
    // Fallback: body text excluding widget
    const cloneText = Array.from(document.body ? document.body.children : [])
      .filter((ch) => ch.id !== ROOT_ID)
      .map((ch) => ch.innerText || '')
      .join(' ');
    return norm(cloneText);
  }

  function getNextPendingMemberIndex(app) {
    const list = Array.isArray(app.members) ? app.members : [];
    if (!list.length) return -1;
    const rcKey = detectSmartPdsAppNo() || 'new';
    const tableText = getMemberTableText();
    for (let i = 0; i < list.length; i++) {
      if (skippedMemberIndexes.has(i)) continue;
      const m = list[i];
      const attemptKey = `${app.id}:${rcKey}:${i}`;
      if (autoAttemptedMembers.has(attemptKey)) continue;
      const mName = norm(m && m.full_name);
      if (mName && tableText.includes(mName)) continue;
      return i;
    }
    return -1;
  }

  function areAllMembersListed(app) {
    const list = Array.isArray(app.members) ? app.members : [];
    if (!list.length) return true;
    const tableText = getMemberTableText();
    return list.every((m, idx) => {
      if (skippedMemberIndexes.has(idx)) return true;
      const mName = norm(m && m.full_name);
      return !mName || tableText.includes(mName);
    });
  }

  async function handleMemberListAuto(app) {
    if (!app || isStepRunning || !isMemberListPage()) return;
    const rcKey = `${app.id}:${detectSmartPdsAppNo() || 'new'}`;
    const nextIdx = getNextPendingMemberIndex(app);

    if (nextIdx >= 0) {
      const attemptKey = `${rcKey}:${nextIdx}`;
      autoAttemptedMembers.add(attemptKey);
      const addEl = findAddAdditionalMemberEl();
      if (!addEl) return;

      setStatus(`Clicking + Add Additional Member (#${nextIdx + 1})...`);
      addEl.scrollIntoView({ block: 'center' });
      addEl.click();

      let opened = await waitForCondition(() => isAddMemberFormPage(), 2200, 150);
      if (!opened) {
        // Fallback: click text leaf inside Add Additional Member wrapper
        const leaf = Array.from(document.querySelectorAll('span, p, div, button'))
          .filter((el) => !insideWidget(el) && isVisible(el) && norm(el.textContent) === 'add additional member')
          .pop();
        if (leaf) {
          leaf.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
          leaf.click();
          opened = await waitForCondition(() => isAddMemberFormPage(), 4000, 200);
        }
      }

      if (opened) {
        await sleep(700);
        await fillMember(app, nextIdx);
      }
      return;
    }

    // All members added -> auto click Next to move to Common Details
    if (areAllMembersListed(app) && autoMemberNextKey !== rcKey) {
      autoMemberNextKey = rcKey;
      setStatus('All members added! Clicking Next...');
      await sleep(1200);
      const nextBtn = findPageButton('next');
      if (nextBtn) nextBtn.click();
    }
  }

  function scheduleAutoHandleMemberList() {
    if (!autoPilotEnabled || !activeApp || isStepRunning) return;
    if (!isMemberListPage()) return;

    const rcKey = `${activeApp.id}:${detectSmartPdsAppNo() || 'new'}`;
    const nextIdx = getNextPendingMemberIndex(activeApp);
    const readyForNext = nextIdx === -1 && areAllMembersListed(activeApp) && autoMemberNextKey !== rcKey;
    if (nextIdx === -1 && !readyForNext) return;

    if (autoMemberTimer) clearTimeout(autoMemberTimer);
    autoMemberTimer = setTimeout(async () => {
      autoMemberTimer = null;
      if (!autoPilotEnabled) return;
      if (isForceRefillPending('member_list')) consumeForceRefill();
      await handleMemberListAuto(activeApp);
    }, 900);
  }

  function scheduleAutoFillAddMember() {
    if (!autoPilotEnabled || !activeApp || isStepRunning) return;
    if (!isAddMemberFormPage()) return;

    const list = Array.isArray(activeApp.members) ? activeApp.members : [];
    if (!list.length) return;

    let targetIdx = getSavedLastMemberIdx(activeApp.id);
    if (targetIdx < 0 || targetIdx >= list.length || skippedMemberIndexes.has(targetIdx)) {
      targetIdx = list.findIndex((_, i) => !skippedMemberIndexes.has(i));
    }
    if (targetIdx < 0) return;

    const addKey = `${activeApp.id}:${targetIdx}:${detectSmartPdsAppNo() || 'new'}`;
    if (autoFilledAddMemberKey === addKey) return;

    const nameInputs = findControlsByLabel(['Full Name'], 'input[type="text"], input:not([type])');
    const formEmpty = !nameInputs[0] || !String(nameInputs[0].value || '').trim();
    const forceRefill = isForceRefillPending('add_member');
    if (!formEmpty && !forceRefill) return;

    if (autoAddMemberTimer) clearTimeout(autoAddMemberTimer);
    autoAddMemberTimer = setTimeout(async () => {
      autoAddMemberTimer = null;
      if (!autoPilotEnabled || !activeApp || isStepRunning) return;
      if (!isAddMemberFormPage()) return;
      if (autoFilledAddMemberKey === addKey) return;
      autoFilledAddMemberKey = addKey;
      const wasForced = isForceRefillPending('add_member');
      if (wasForced) consumeForceRefill();
      setStatus(wasForced
        ? `🔄 Refreshed! Re-filling Member #${targetIdx + 1}...`
        : `Add Member detected! Auto-filling Member #${targetIdx + 1}...`);
      await fillMember(activeApp, targetIdx);
    }, 900);
  }

  function isCommonDetailsPage() {
    const text = document.body ? document.body.innerText : '';
    return text.includes('Gas Connection Status')
      && text.includes('FPS Mapping')
      && text.includes('Enclosures');
  }

  function scheduleAutoFillCommon() {
    if (!autoPilotEnabled || !activeApp || isStepRunning) return;
    if (!isCommonDetailsPage()) return;
    const commonKey = `${activeApp.id}:${detectSmartPdsAppNo() || 'new'}`;
    if (autoFilledCommonKey === commonKey) return;

    if (autoCommonTimer) clearTimeout(autoCommonTimer);
    autoCommonTimer = setTimeout(async () => {
      autoCommonTimer = null;
      if (!autoPilotEnabled || !activeApp || isStepRunning) return;
      if (!isCommonDetailsPage()) return;
      const keyNow = `${activeApp.id}:${detectSmartPdsAppNo() || 'new'}`;
      if (autoFilledCommonKey === keyNow) return;
      autoFilledCommonKey = keyNow;
      const wasForced = isForceRefillPending('common');
      if (wasForced) consumeForceRefill();
      setStatus(wasForced ? '🔄 Refreshed! Re-filling Common Details...' : 'Common Details detected! Auto-filling...');
      await fillStep4Common(activeApp);
    }, 900);
  }

  function isRcDashboardPage() {
    return !!findPageButton('apply new rc');
  }

  function isHofDetailsPage() {
    const text = document.body ? document.body.innerText : '';
    return text.includes('Head of Family Name')
      && text.includes('Caste Category Type')
      && !text.includes('Present Residence Address');
  }

  function isHofFormEmpty() {
    const hofNameInputs = findControlsByLabel(['Head of Family Name'], 'input[type="text"], input:not([type])');
    return !hofNameInputs[0] || !String(hofNameInputs[0].value || '').trim();
  }

  function scheduleAutoFillHof() {
    if (!autoPilotEnabled || !activeApp || isStepRunning) return;
    if (!isHofDetailsPage()) return;
    const forceRefill = isForceRefillPending('hof');
    if (!isHofFormEmpty() && !forceRefill) return;
    const hofKey = String(activeApp.id);
    if (autoFilledHofKey === hofKey) return;

    if (autoHofTimer) clearTimeout(autoHofTimer);
    autoHofTimer = setTimeout(async () => {
      autoHofTimer = null;
      if (!autoPilotEnabled || !activeApp || isStepRunning) return;
      const forceNow = isForceRefillPending('hof');
      if (!isHofDetailsPage() || (!isHofFormEmpty() && !forceNow)) return;
      if (autoFilledHofKey === String(activeApp.id)) return;
      autoFilledHofKey = String(activeApp.id);
      if (forceNow) consumeForceRefill();
      setStatus(forceNow
        ? `🔄 Refreshed! Re-filling HOF ${activeApp.hof_name}...`
        : `HOF Details detected! Auto-filling ${activeApp.hof_name}...`);
      await fillStep1Hof(activeApp);
    }, 800);
  }

  function isPreviewSavePage() {
    const saveAppBtn = findPageButton('save application');
    if (!saveAppBtn) return false;
    const text = document.body ? document.body.innerText : '';
    return text.includes('Other Details') || !!findPageButton('edit application');
  }

  async function clickAnyConfirmOkModal(timeoutMs = 3000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const btn = findPageButton('yes')
        || findPageButton('confirm')
        || findPageButton('submit')
        || findPageButton('ok')
        || findPageButton('proceed');
      if (btn) {
        btn.click();
        return true;
      }
      await sleep(250);
    }
    return false;
  }

  function isApplicationSavedModal() {
    const text = getPageTextWithoutWidget();
    return /Application\s+Saved\s+Successfully/i.test(text) && !!findPageButton('go to dashboard');
  }

  async function clickGoToDashboard(timeoutMs = 5000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const btn = findPageButton('go to dashboard');
      if (btn) {
        setStatus('Clicking Go to Dashboard...');
        btn.scrollIntoView({ block: 'center' });
        btn.click();
        await waitForCondition(() => isRcDashboardPage(), 6000, 250);
        return true;
      }
      await sleep(250);
    }
    return false;
  }

  let lastSavedModalHandledAt = 0;

  async function handleSavedSuccessModalAuto() {
    if (!autoPilotEnabled || isStepRunning) return;
    if (Date.now() - lastSavedModalHandledAt < 3000) return;
    if (!isApplicationSavedModal()) return;

    lastSavedModalHandledAt = Date.now();
    isStepRunning = true;
    try {
      const rcNo = detectSmartPdsAppNo() || lastCapturedRcNo || (activeApp ? String(activeApp.smartpds_app_no || '').trim() : '');
      if (rcNo) setCapturedRcNo(rcNo);

      if (activeApp) {
        setStatus(`Saving RC No (${rcNo || 'N/A'}) & marking Completed...`);
        const completeRes = await new Promise((resolve) => {
          safeSendMessage({
            type: 'COMPLETE_APP',
            id: activeApp.id,
            smartpds_app_no: rcNo,
            remarks: buildCompletionRemarks('Auto-submitted via Smart PDS Auto-Pilot')
          }, resolve, 12000);
        });
        if (completeRes && completeRes.success) {
          setStatus(`✅ Completed! ${rcNo || activeApp.app_ref} -> Going to Dashboard...`);
          setActiveApp(null);
          renderBody();
        } else {
          setStatus(`Portal sync failed: ${(completeRes && completeRes.message) || 'retry Mark Completed'}`);
          return;
        }
      } else {
        setStatus(`✅ Saved (${rcNo || 'Done'}) -> Going to Dashboard...`);
      }

      await sleep(800);
      await clickGoToDashboard(5000);
      setTimeout(() => pollDashboardForNewApp(), 1800);
    } finally {
      isStepRunning = false;
    }
  }

  async function handlePreviewSaveAuto(app) {
    if (!app || isStepRunning || !isPreviewSavePage()) return;
    isStepRunning = true;
    try {
      let rcNo = detectSmartPdsAppNo() || lastCapturedRcNo || String(app.smartpds_app_no || '').trim();
      if (rcNo) setCapturedRcNo(rcNo);

      setStatus(`Final Preview ready! Clicking Save Application (${rcNo || app.app_ref})...`);
      await sleep(1200);

      const saveAppBtn = findPageButton('save application');
      if (!saveAppBtn) return;

      saveAppBtn.scrollIntoView({ block: 'center' });
      saveAppBtn.click();

      // Handle optional confirmation modal (Yes / Confirm / Submit / OK)
      await sleep(1000);
      await clickAnyConfirmOkModal(2000);

      // Wait up to 8s for "Application Saved Successfully!" + "Go to Dashboard" modal
      await waitForCondition(() => isApplicationSavedModal(), 8000, 250);

      // Re-scan DOM for RC2026... from final "Application Saved Successfully!" modal
      const freshRc = detectSmartPdsAppNo();
      if (freshRc) {
        rcNo = freshRc;
        setCapturedRcNo(freshRc);
      }

      setStatus(`Saving RC No (${rcNo || 'N/A'}) & marking Completed...`);
      const completeRes = await new Promise((resolve) => {
        safeSendMessage({
          type: 'COMPLETE_APP',
          id: app.id,
          smartpds_app_no: rcNo,
          remarks: buildCompletionRemarks('Auto-submitted via Smart PDS Auto-Pilot')
        }, resolve, 12000);
      });

      if (completeRes && completeRes.success) {
        setStatus(`✅ Completed! ${rcNo || app.app_ref} -> Go to Dashboard...`);
        setActiveApp(null);
        renderBody();
        await sleep(800);
        await clickGoToDashboard(5000);
        // Back on Home/Dashboard page -> immediately check for next pending app
        setTimeout(() => pollDashboardForNewApp(), 1800);
      } else {
        setStatus(`Save clicked, portal sync failed: ${(completeRes && completeRes.message) || 'retry Mark Completed'}`);
      }
    } finally {
      isStepRunning = false;
    }
  }

  function scheduleAutoSavePreview() {
    if (!autoPilotEnabled || !activeApp || isStepRunning) return;
    if (!isPreviewSavePage()) return;
    const prevKey = `${activeApp.id}:${detectSmartPdsAppNo() || lastCapturedRcNo || 'preview'}`;
    if (autoSavedPreviewKey === prevKey) return;

    if (autoPreviewTimer) clearTimeout(autoPreviewTimer);
    autoPreviewTimer = setTimeout(async () => {
      autoPreviewTimer = null;
      if (!autoPilotEnabled || !activeApp || isStepRunning) return;
      if (!isPreviewSavePage()) return;
      const keyNow = `${activeApp.id}:${detectSmartPdsAppNo() || lastCapturedRcNo || 'preview'}`;
      if (autoSavedPreviewKey === keyNow) return;
      autoSavedPreviewKey = keyNow;
      await handlePreviewSaveAuto(activeApp);
    }, 1000);
  }

  async function pollDashboardForNewApp() {
    if (!autoPilotEnabled || isStepRunning || isPollingDashboard) return;
    if (!isRcDashboardPage()) return;

    // If activeApp already exists while back on Dashboard (e.g. fresh click Apply New RC)
    if (activeApp) {
      const applyBtn = findPageButton('apply new rc');
      if (applyBtn && !autoStartedAppIds.has('clicked:' + activeApp.id)) {
        autoStartedAppIds.add('clicked:' + activeApp.id);
        setStatus(`Opening Apply New RC for ${activeApp.hof_name}...`);
        applyBtn.click();
        const openedHof = await waitForCondition(() => isHofDetailsPage(), 8000, 250);
        if (openedHof) {
          await sleep(800);
          scheduleAutoFillHof();
        }
      }
      return;
    }

    isPollingDashboard = true;
    try {
      const res = await new Promise((resolve) => {
        safeSendMessage({ type: 'FETCH_QUEUE' }, resolve, 8000);
      });
      if (!res || !res.success) return;

      queue = Array.isArray(res.queue) ? res.queue : [];
      renderBody();

      const pendingCandidates = queue.filter((x) => !autoStartedAppIds.has(String(x.id)));
      const nextApp = pendingCandidates.find((x) => String(x.status).toUpperCase() === 'PENDING')
        || pendingCandidates[0]
        || null;

      if (!nextApp) {
        setStatus(`🤖 Watching for new data... (${queue.length} in queue)`);
        return;
      }

      if (!autoPilotEnabled || isStepRunning || !isRcDashboardPage()) return;

      autoStartedAppIds.add(String(nextApp.id));
      autoStartedAppIds.add('clicked:' + nextApp.id);
      setActiveApp(nextApp);
      renderBody();
      setStatus(`🚀 New data: ${nextApp.hof_name}! Clicking Apply New RC...`);

      safeSendMessage({ type: 'START_APP', id: nextApp.id }, null, 6000);

      const applyBtn = findPageButton('apply new rc');
      if (applyBtn) {
        applyBtn.scrollIntoView({ block: 'center' });
        applyBtn.click();
        const openedHof = await waitForCondition(() => isHofDetailsPage(), 8000, 250);
        if (openedHof) {
          await sleep(800);
          autoFilledHofKey = String(nextApp.id);
          await fillStep1Hof(nextApp);
        }
      }
    } finally {
      isPollingDashboard = false;
    }
  }

  function getCurrentPageSignature() {
    if (isApplicationSavedModal()) return 'saved_modal';
    if (isRcDashboardPage()) return 'dashboard';
    if (isHofDetailsPage()) return 'hof';
    if (isAddressDetailsPage()) return 'address';
    if (isAddMemberFormPage()) return 'add_member';
    if (isMemberListPage()) return 'member_list';
    if (isCommonDetailsPage()) return 'common';
    if (isPreviewSavePage()) return 'preview';
    return 'page:' + (window.location.pathname || '/');
  }

  function checkStuckAndRecover() {
    if (!autoPilotEnabled || !activeApp) {
      lastProgressSig = '';
      markProgress();
      return;
    }

    const sig = getCurrentPageSignature();
    if (sig === 'dashboard' || sig === 'saved_modal') {
      lastProgressSig = sig;
      markProgress();
      return;
    }

    if (sig !== lastProgressSig) {
      lastProgressSig = sig;
      markProgress();
      return;
    }

    const stuckMs = Date.now() - lastProgressAt;
    const thresholdMs = isStepRunning ? 85000 : 40000;
    if (stuckMs < thresholdMs) return;

    const retryCount = getStuckRetryCount(activeApp.id, sig);
    if (retryCount >= MAX_STUCK_RELOADS) {
      setStatus(`⚠️ Page "${sig}" stuck after ${MAX_STUCK_RELOADS} refreshes — check manually.`);
      markProgress();
      return;
    }

    const nextRetry = retryCount + 1;
    setStuckRetryCount(activeApp.id, sig, nextRetry);
    try {
      sessionStorage.setItem(SESSION_FORCE_REFILL_KEY, JSON.stringify({
        appId: String(activeApp.id),
        sig,
        at: Date.now()
      }));
    } catch (_) {}

    setStatus(`🔄 Stuck on "${sig}" — Refreshing & retrying (${nextRetry}/${MAX_STUCK_RELOADS})...`);
    setTimeout(() => {
      window.location.reload();
    }, 900);
  }

  function triggerAllAutoChecks() {
    clickStayLoggedInPopup();
    dismissNfsaHofPopup();
    const foundRc = detectSmartPdsAppNo();
    if (foundRc) setCapturedRcNo(foundRc);

    const curSig = getCurrentPageSignature();
    if (curSig !== lastProgressSig) {
      lastProgressSig = curSig;
      markProgress();
    }

    if (autoPilotEnabled && !isStepRunning && isApplicationSavedModal()) {
      handleSavedSuccessModalAuto();
      return;
    }

    if (activeApp) {
      clickConsentCheckAndSave();
      scheduleAutoFillHof();
      scheduleAutoFillAddress();
      scheduleAutoHandleMemberList();
      scheduleAutoFillAddMember();
      scheduleAutoFillCommon();
      scheduleAutoSavePreview();
    } else if (autoPilotEnabled && isRcDashboardPage()) {
      pollDashboardForNewApp();
    }
  }

  // Watch for Consent modal, RC20... app no, & full Smart PDS Auto-Pilot transitions
  const consentObserver = new MutationObserver(() => {
    triggerAllAutoChecks();
  });
  if (document.body) {
    consentObserver.observe(document.body, { childList: true, subtree: true });
    setTimeout(() => {
      triggerAllAutoChecks();
    }, 900);
  }

  // Poll every 5 seconds while sitting on Dashboard / Rc Application page + keep Smart PDS session alive + stuck watchdog
  let pollTickCount = 0;
  dashboardPollInterval = setInterval(() => {
    pollTickCount++;
    clickStayLoggedInPopup();
    dismissNfsaHofPopup();
    // Every 45s send a gentle activity ping so inactivity logout timer stays reset
    if (pollTickCount % 9 === 0) {
      try {
        document.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: 12, clientY: 12 }));
      } catch (_) {}
    }
    if (autoPilotEnabled && activeApp) {
      checkStuckAndRecover();
    } else if (autoPilotEnabled && !isStepRunning && !activeApp && isRcDashboardPage()) {
      pollDashboardForNewApp();
    }
  }, 5000);

  function isPhotoUploaded() {
    const txt = (document.body ? document.body.innerText : '').toLowerCase();
    if (txt.includes('retake photo') || txt.includes('remove photo') || txt.includes('change photo')) {
      return true;
    }
    const imgs = Array.from(document.querySelectorAll('img')).filter((img) => !insideWidget(img) && isVisible(img));
    return imgs.some((img) => {
      const src = String(img.getAttribute('src') || '');
      return src.startsWith('data:image/') || src.startsWith('blob:');
    });
  }

  function isDocFilenameVisible(filename) {
    const base = String(filename || '').replace(/\.[^.]+$/, '').toLowerCase();
    const shortPrefix = base.slice(0, 14);
    if (!shortPrefix || shortPrefix.length < 5) return false;
    const bodyText = (document.body ? document.body.innerText : '').toLowerCase();
    return bodyText.includes(shortPrefix);
  }

  function findFileInputCandidates(patterns, opts = {}) {
    const usedSet = opts.usedInputs instanceof Set ? opts.usedInputs : null;
    const allFileInputs = Array.from(document.querySelectorAll('input[type="file"]'))
      .filter((f) => !insideWidget(f) && !f.disabled && (!usedSet || !usedSet.has(f)));

    const ranked = [];
    const pushUnique = (el) => {
      if (el && !ranked.includes(el) && !el.disabled && !insideWidget(el) && (!usedSet || !usedSet.has(el))) {
        ranked.push(el);
      }
    };

    // 1. Match via label element -> htmlFor or closest ancestor container
    const labels = Array.from(document.querySelectorAll('label, p, div, span, h6'))
      .filter((el) => !insideWidget(el) && el.children.length <= 2 && el.textContent && el.textContent.trim().length < 90);

    for (const lbl of labels) {
      if (!matchAnyPattern(lbl.textContent, patterns)) continue;
      if (lbl.tagName === 'LABEL' && lbl.htmlFor) {
        const byId = document.getElementById(lbl.htmlFor);
        if (byId && byId.type === 'file') pushUnique(byId);
      }
      let container = lbl.parentElement;
      for (let depth = 0; depth < 5 && container; depth++, container = container.parentElement) {
        const found = Array.from(container.querySelectorAll('input[type="file"]'))
          .filter((f) => !insideWidget(f) && !f.disabled && (!usedSet || !usedSet.has(f)));
        if (found.length === 1) {
          pushUnique(found[0]);
          break;
        }
        if (found.length > 1 && opts.kind === 'photo') {
          // Inside photo box there may be Choose file + Open Camera (capture) inputs
          const nonCapture = found.filter((f) => !f.hasAttribute('capture'));
          nonCapture.forEach(pushUnique);
          found.forEach(pushUnique);
          break;
        }
      }
    }

    // 2. Match via input attributes or ancestor text
    for (const inp of allFileInputs) {
      const meta = [inp.id, inp.name, inp.getAttribute('aria-label')].join(' ');
      if (matchAnyPattern(meta, patterns)) {
        pushUnique(inp);
        continue;
      }
      let node = inp.parentElement;
      for (let d = 0; d < 6 && node; d++, node = node.parentElement) {
        const siblingFiles = node.querySelectorAll('input[type="file"]').length;
        if (siblingFiles > 1) break;
        if (matchAnyPattern(node.textContent || '', patterns)) {
          pushUnique(inp);
          break;
        }
      }
    }

    // 3. Kind-based preference (photo = image-only accept without pdf; doc = accepts pdf or non-photo)
    if (opts.kind === 'photo') {
      allFileInputs
        .filter((f) => {
          const acc = String(f.getAttribute('accept') || '').toLowerCase();
          return (acc.includes('image') || acc.includes('png') || acc.includes('jpg') || acc.includes('jpeg')) && !acc.includes('pdf');
        })
        .forEach(pushUnique);
    } else if (opts.kind === 'doc') {
      allFileInputs
        .filter((f) => {
          const acc = String(f.getAttribute('accept') || '').toLowerCase();
          return acc.includes('pdf');
        })
        .forEach(pushUnique);
    }

    // 4. Fallback index + remaining inputs
    if (typeof opts.fallbackIndex === 'number' && allFileInputs[opts.fallbackIndex]) {
      pushUnique(allFileInputs[opts.fallbackIndex]);
    }
    allFileInputs.forEach(pushUnique);

    return ranked;
  }

  async function normalizePhotoFile(file) {
    const validMime = file.type === 'image/png' || file.type === 'image/jpeg';
    if (validMime && file.size <= 950 * 1024) return file;
    try {
      const bitmap = await createImageBitmap(file);
      const maxDim = 800;
      const scale = Math.min(1, maxDim / Math.max(bitmap.width || 1, bitmap.height || 1));
      const w = Math.max(1, Math.round(bitmap.width * scale));
      const h = Math.max(1, Math.round(bitmap.height * scale));
      const canvas = document.createElement('canvas');
      canvas.width = w;
      canvas.height = h;
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, w, h);
      ctx.drawImage(bitmap, 0, 0, w, h);
      bitmap.close();
      const blob = await new Promise((res) => canvas.toBlob(res, 'image/jpeg', 0.85));
      if (!blob) return file;
      const base = String(file.name || 'photo').replace(/\.[^.]+$/, '');
      return new File([blob], base + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    } catch (_) {
      return file;
    }
  }

  function dispatchFileToInput(targetInput, file) {
    try { targetInput.value = ''; } catch (_) {}
    try {
      const tracker = targetInput._valueTracker;
      if (tracker && typeof tracker.setValue === 'function') {
        tracker.setValue('__wb_reset_' + Date.now());
      }
    } catch (_) {}

    const dt = new DataTransfer();
    dt.items.add(file);

    const filesDesc = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'files');
    if (filesDesc && typeof filesDesc.set === 'function') {
      filesDesc.set.call(targetInput, dt.files);
    } else {
      targetInput.files = dt.files;
    }

    targetInput.dispatchEvent(new Event('input', { bubbles: true, composed: true }));
    targetInput.dispatchEvent(new Event('change', { bubbles: true, composed: true }));
    return dt;
  }

  function dispatchDropFallback(targetInput, file) {
    try {
      const dt = new DataTransfer();
      dt.items.add(file);
      let zone = targetInput.parentElement;
      for (let d = 0; d < 4 && zone; d++, zone = zone.parentElement) {
        if (isVisible(zone)) {
          zone.dispatchEvent(new DragEvent('dragenter', { bubbles: true, cancelable: true, dataTransfer: dt }));
          zone.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt }));
          zone.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
          break;
        }
      }
    } catch (_) {}
  }

  async function waitForCondition(fn, timeoutMs = 1400, stepMs = 150) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      if (fn()) return true;
      await sleep(stepMs);
    }
    return !!fn();
  }

  async function createBlankWhitePageFile(filename = 'general_blank_page.jpg') {
    const canvas = document.createElement('canvas');
    canvas.width = 595;
    canvas.height = 842;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    const blob = await new Promise((res) => canvas.toBlob(res, 'image/jpeg', 0.9));
    return new File([blob], filename, { type: 'image/jpeg', lastModified: Date.now() });
  }

  async function attachFileByLabel(patterns, url, opts = {}) {
    if (!url && !opts.localFile) return { ok: false, reason: 'no_url' };

    if (opts.kind === 'photo' && isPhotoUploaded()) {
      return { ok: true, filename: 'already_uploaded', already: true };
    }

    const candidates0 = findFileInputCandidates(patterns, opts);
    if (!candidates0.length) {
      console.warn('[WB SmartPDS] File input not found for:', patterns);
      return { ok: false, reason: 'input_not_found' };
    }

    let file = opts.localFile || null;
    if (!file) {
      const resp = await new Promise((resolve) => {
        safeSendMessage({ type: 'FETCH_FILE', url }, resolve, 15000);
      });
      if (!resp || !resp.success || !resp.base64) {
        console.warn('[WB SmartPDS] File fetch failed:', url, resp);
        return { ok: false, reason: (resp && resp.message) || 'fetch_failed' };
      }

      const bin = atob(resp.base64);
      const arr = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) arr[i] = bin.charCodeAt(i);
      file = new File([arr], resp.filename || 'document.jpg', {
        type: resp.mime || 'image/jpeg',
        lastModified: Date.now()
      });
      if (opts.kind === 'photo') {
        file = await normalizePhotoFile(file);
      }
    }

    const verifyFn = opts.kind === 'photo'
      ? () => isPhotoUploaded()
      : () => isDocFilenameVisible(file.name);

    const maxAttempts = opts.kind === 'photo' ? 3 : 2;
    let lastInput = null;

    for (let attempt = 0; attempt < maxAttempts; attempt++) {
      const freshCandidates = findFileInputCandidates(patterns, opts);
      const targetInput = freshCandidates[attempt] || freshCandidates[0] || candidates0[0];
      if (!targetInput) break;
      lastInput = targetInput;

      // Fresh File instance on retries so React never skips due to identical object reference
      const attemptFile = attempt === 0
        ? file
        : new File([file], file.name, { type: file.type, lastModified: Date.now() + attempt });

      dispatchFileToInput(targetInput, attemptFile);

      if (await waitForCondition(verifyFn, opts.kind === 'photo' ? 1400 : 1000, 150)) {
        if (opts.usedInputs instanceof Set) opts.usedInputs.add(targetInput);
        return { ok: true, filename: attemptFile.name, verified: true };
      }

      // If standard input change did not trigger UI update, also try dropzone event
      dispatchDropFallback(targetInput, attemptFile);
      if (await waitForCondition(verifyFn, 700, 150)) {
        if (opts.usedInputs instanceof Set) opts.usedInputs.add(targetInput);
        return { ok: true, filename: attemptFile.name, verified: true };
      }

      await sleep(300);
    }

    if (opts.usedInputs instanceof Set && lastInput) {
      opts.usedInputs.add(lastInput);
    }

    if (opts.kind === 'photo') {
      console.warn('[WB SmartPDS] Photo did not confirm preview after retries:', file.name, 'inputs tried:', candidates0.length);
      return { ok: false, reason: 'photo_not_confirmed' };
    }
    return { ok: true, filename: file.name, verified: false };
  }

  function closeDatepicker() {
    try {
      if (document.activeElement && typeof document.activeElement.blur === 'function') {
        document.activeElement.blur();
      }
      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', keyCode: 27, bubbles: true }));
      const heading = document.querySelector('h1, h2, h3, h4');
      if (heading && !insideWidget(heading)) heading.click();
    } catch (_) {}
  }

  function getPageTextWithoutWidget() {
    if (!document.body) return '';
    return Array.from(document.body.children)
      .filter((ch) => ch.id !== ROOT_ID)
      .map((ch) => ch.innerText || '')
      .join('\n');
  }

  function findPageButton(exactText) {
    const want = norm(exactText);
    return Array.from(document.querySelectorAll('button, [role="button"]'))
      .filter((b) => !insideWidget(b) && isVisible(b) && !b.disabled)
      .find((b) => norm(b.textContent) === want);
  }

  function findBackButton() {
    return Array.from(document.querySelectorAll('button, a, [role="button"]'))
      .filter((el) => !insideWidget(el) && isVisible(el) && !el.disabled)
      .find((el) => {
        const cleaned = String(el.textContent || '').replace(/[\u2190-\u2193\u27f5\u27f6]/g, ' ');
        return norm(cleaned) === 'back';
      }) || null;
  }

  function findHeaderHomeBrand() {
    const allEls = Array.from(document.querySelectorAll('header a, header button, header div, header span, header p, header img, nav a, nav div, nav img, a, div, span, p, img'))
      .filter((el) => !insideWidget(el) && isVisible(el));

    const textHits = allEls.filter((el) => {
      const r = el.getBoundingClientRect();
      if (!r || r.width < 15 || r.height < 10 || r.top > 110 || r.left > 480) return false;
      const t = norm(el.textContent || '');
      return t.includes('ministry of consumer affairs')
        || t.includes('department of food and public distribution')
        || t.includes('government of india');
    });

    if (textHits.length) {
      const clickable = textHits.find((el) => {
        const tag = el.tagName;
        if (tag === 'A' || tag === 'BUTTON' || el.getAttribute('role') === 'button') return true;
        return window.getComputedStyle(el).cursor === 'pointer';
      });
      if (clickable) return clickable;
      const leaf = textHits[textHits.length - 1];
      return leaf.closest('a, button, [role="button"]') || leaf;
    }

    const logoImg = allEls.find((el) => {
      if (el.tagName !== 'IMG') return false;
      const r = el.getBoundingClientRect();
      return r && r.width >= 16 && r.height >= 16 && r.top <= 100 && r.left <= 320;
    });
    if (logoImg) {
      return logoImg.closest('a, button, [role="button"]') || logoImg;
    }
    return null;
  }

  async function navigateToSmartPdsHome() {
    const brand = findHeaderHomeBrand();
    if (brand) {
      setStatus('🏠 Returning to Smart PDS Home page...');
      brand.scrollIntoView({ block: 'center' });
      brand.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
      brand.click();
      await sleep(700);
      await clickAnyConfirmOkModal(1200);
      const moved = await waitForCondition(() => !isHofDetailsPage() || isRcDashboardPage(), 4500, 200);
      if (moved) return true;
    }
    const backBtn = findBackButton();
    if (backBtn) {
      backBtn.scrollIntoView({ block: 'center' });
      backBtn.click();
      await waitForCondition(() => isRcDashboardPage() || !isHofDetailsPage(), 4000, 200);
      return true;
    }
    return false;
  }

  function detectDuplicateUidError() {
    const text = getPageTextWithoutWidget();
    const dupMatch = text.match(/(?:duplicate\s+uid[\s\S]{0,300}|already\s+registered\s+under\s+rc[\s\S]{0,160}|uid\s+already\s+exists[\s\S]{0,200})/i);
    if (!dupMatch) return null;
    const snippet = dupMatch[0].replace(/\s+/g, ' ').trim();
    const rcMatch = snippet.match(/RC\s*ID\s*[:#-]?\s*(RC\d{8,24})/i) || snippet.match(/\b(RC20\d{8,22})\b/i);
    const memMatch = snippet.match(/Member\s*ID\s*[:#-]?\s*(M\d{8,24})/i);
    return {
      raw: snippet.slice(0, 260),
      rcId: rcMatch ? rcMatch[1].toUpperCase() : '',
      memberId: memMatch ? memMatch[1].toUpperCase() : ''
    };
  }

  function hasPageValidationError() {
    const bodyText = getPageTextWithoutWidget();
    return /\bField is required\b/i.test(bodyText)
      || /Please fill all mandatory fields/i.test(bodyText);
  }

  async function clickSaveThenNext(expectConsent = false, preSaveDelayMs = 2500) {
    lastDuplicateUidError = null;
    dismissNfsaHofPopup();
    closeDatepicker();
    if (preSaveDelayMs > 0) {
      setStatus(`Waiting ${(preSaveDelayMs / 1000).toFixed(1)}s before Save...`);
      await sleep(preSaveDelayMs);
    }
    dismissNfsaHofPopup();
    const saveBtn = findPageButton('save');
    if (saveBtn) {
      setStatus('Clicking Save...');
      saveBtn.click();
      if (expectConsent) {
        await waitAndClickConsent(4000);
      }
      // Poll for Duplicate UID toast during post-Save API response window
      const waitEnd = Date.now() + 2400;
      while (Date.now() < waitEnd) {
        const dup = detectDuplicateUidError();
        if (dup) {
          lastDuplicateUidError = dup;
          setStatus(`⚠️ Duplicate UID detected${dup.rcId ? ' (' + dup.rcId + ')' : ''}`);
          return false;
        }
        await sleep(200);
      }
    }
    const dupAfter = detectDuplicateUidError();
    if (dupAfter) {
      lastDuplicateUidError = dupAfter;
      setStatus(`⚠️ Duplicate UID detected${dupAfter.rcId ? ' (' + dupAfter.rcId + ')' : ''}`);
      return false;
    }
    if (hasPageValidationError()) {
      setStatus('Save blocked: check highlighted required field.');
      return false;
    }
    // Wait up to 5s for Next button to become enabled, checking for delayed Duplicate UID toast too
    const start = Date.now();
    while (Date.now() - start < 5000) {
      const dupLate = detectDuplicateUidError();
      if (dupLate) {
        lastDuplicateUidError = dupLate;
        setStatus(`⚠️ Duplicate UID detected${dupLate.rcId ? ' (' + dupLate.rcId + ')' : ''}`);
        return false;
      }
      const nextBtn = findPageButton('next');
      if (nextBtn) {
        setStatus('Clicking Next...');
        nextBtn.click();
        return true;
      }
      await sleep(250);
    }
    return false;
  }

  // ==================== STEP AUTO-FILLERS ====================

  async function fillStep1Hof(app) {
    if (isStepRunning) return;
    isStepRunning = true;
    lastDuplicateUidError = null;
    clearSkippedMembers();
    autoFilledAddressKey = '';
    autoAttemptedMembers = new Set();
    autoMemberNextKey = '';
    autoFilledCommonKey = '';
    try {
      const h = app.hof || {};
      const d = app.documents || {};
      let filled = 0;

      if (fillText(['Head of Family Name'], h.full_name)) filled++;
      if (fillText(["Father's Name", 'Father Name'], h.father_name)) filled++;
      if (fillText(["Mother's Name", 'Mother Name'], h.mother_name)) filled++;
      if (fillSelect(['Gender'], h.gender)) {
        filled++;
        await sleep(250);
        dismissNfsaHofPopup();
      }
      if (fillText(['DOB', 'Date of Birth'], h.dob)) {
        filled++;
        await sleep(200);
        dismissNfsaHofPopup();
        closeDatepicker();
      }
      if (fillSelect(['Marital Status'], h.marital_status)) filled++;
      await sleep(250); // Let Marital Status unlock Spouse Name if Married
      if (h.spouse_name) fillText(['Spouse Name'], h.spouse_name);
      if (fillAadhaarField(h.aadhaar_no || app.hof_aadhaar)) filled++;
      setCheckboxByLabel(['consent to the use of my aadhaar', 'aadhaar for identity verification'], true);
      if (h.email) fillText(['Email ID'], h.email);
      fillSelect(['Nationality'], h.nationality || 'Indian');
      if (fillText(['Phone Number'], h.phone_no)) filled++;

      if (fillSelect(['Occupation status', 'Occupation'], h.occupation)) filled++;
      if (fillSelect(['Qualification'], h.qualification)) filled++;
      if (fillText(['Annual income in Rs', 'Annual income'], h.annual_income)) filled++;
      if (fillText(['Income Certificate ID'], h.income_cert_id)) filled++;
      setRadioByLabel(['Is PAN Number Available'], h.pan_available || 'No');
      if (h.pan_available === 'Yes' && h.pan_no) {
        await sleep(250);
        fillText(['PAN Number'], h.pan_no);
      }

      setRadioByLabel(['MGNREGA Status'], h.mgnrega || 'No');
      if (h.epic_no) fillText(['EPIC no', 'Voter ID'], h.epic_no);
      if (await fillCasteCategory(h.caste_category)) filled++;
      await sleep(450); // Wait for Caste Category selection to unlock Caste Cert & Doc
      const casteValStr = String(h.caste_category || '').trim();
      const isGeneralHof = casteValStr.startsWith('4-')
        || casteValStr.startsWith('6-')
        || casteValStr.includes('सामान्य')
        || casteValStr.toLowerCase().includes('general');
      const rawCasteCert = String(h.caste_cert_no || '').trim();
      const casteCertVal = rawCasteCert || (isGeneralHof ? '123456' : '');
      if (casteCertVal && fillText(['Caste Certificate Number'], casteCertVal)) filled++;

      setRadioByLabel(['Critical Illness'], h.critical_illness || 'No');
      setRadioByLabel(['Disability'], h.disability || 'No');
      if (fillSelect(['Select Category'], h.single_member_type || 'Non-single Member Family')) filled++;

      await sleep(350);

      let filesOk = 0;
      const notes = [];
      const usedInputs = new Set();
      const hofPhotoUrl = d.hof_photo || d.family_photo || '';
      const mergedDocUrl = d.merged_doc || d.address_proof || d.hof_caste_doc || '';
      const hofCasteDocUrl = d.hof_caste_doc || mergedDocUrl;

      if (hofPhotoUrl) {
        setStatus('Uploading HOF photograph...');
        const r1 = await attachFileByLabel(['Upload photograph', 'Upload Photo', 'Open Camera'], hofPhotoUrl, {
          kind: 'photo',
          fallbackIndex: 0,
          usedInputs
        });
        if (r1.ok) filesOk++; else notes.push('Photo:' + r1.reason);
        await sleep(600);
      }
      if (isGeneralHof && !rawCasteCert) {
        // General category: if Smart PDS still asks for Caste Category Document, upload a blank white page
        const casteDocCandidates = findFileInputCandidates(['Caste Category Document', 'Caste Document'], {
          kind: 'doc',
          fallbackIndex: 1,
          usedInputs
        });
        if (casteDocCandidates.length) {
          setStatus('Uploading blank white page for General Caste Doc...');
          const blankFile = await createBlankWhitePageFile('general_blank_page.jpg');
          const r2 = await attachFileByLabel(['Caste Category Document', 'Caste Document'], '', {
            kind: 'doc',
            fallbackIndex: 1,
            usedInputs,
            localFile: blankFile
          });
          if (r2.ok) filesOk++; else notes.push('CasteBlank:' + r2.reason);
          await sleep(600);
        }
      } else if (hofCasteDocUrl) {
        setStatus('Uploading Caste document...');
        const r2 = await attachFileByLabel(['Caste Category Document', 'Caste Document'], hofCasteDocUrl, {
          kind: 'doc',
          fallbackIndex: 1,
          usedInputs
        });
        if (r2.ok) filesOk++; else notes.push('Caste:' + r2.reason);
        await sleep(600);
      }

      // Re-verify Aadhaar + Caste Category + Caste Cert No + Consent + Photo after async uploads in case React re-rendered
      closeDatepicker();
      if (h.aadhaar_no || app.hof_aadhaar) {
        fillAadhaarField(h.aadhaar_no || app.hof_aadhaar);
      }
      setCheckboxByLabel(['consent to the use of my aadhaar', 'aadhaar for identity verification'], true);
      const casteSel = findCasteSelect();
      if (h.caste_category && (!casteSel || casteSel.selectedIndex <= 0)) {
        await fillCasteCategory(h.caste_category);
        await sleep(300);
      }
      const casteCertInputs = findControlsByLabel(['Caste Certificate Number'], 'input');
      if (casteCertVal && casteCertInputs[0] && !casteCertInputs[0].disabled && !String(casteCertInputs[0].value || '').trim()) {
        fillText(['Caste Certificate Number'], casteCertVal);
      }
      if (hofPhotoUrl && !isPhotoUploaded()) {
        setStatus('Retrying HOF photograph upload...');
        const retryPhoto = await attachFileByLabel(['Upload photograph', 'Upload Photo', 'Open Camera'], hofPhotoUrl, {
          kind: 'photo',
          fallbackIndex: 0
        });
        if (retryPhoto.ok && !notes.includes('Photo:retried')) {
          filesOk = Math.max(filesOk, 1);
        }
      }

      setStatus(`Step 1 HOF filled (${filled} fields, ${filesOk} files)${notes.length ? ' [' + notes.join(', ') + ']' : ''}.`);
      const movedNext = await clickSaveThenNext(true, 2800);

      const dupErr = lastDuplicateUidError || detectDuplicateUidError();
      if (dupErr) {
        const hofName = h.full_name || app.hof_name || 'HOF';
        const rcPart = dupErr.rcId ? ` (RC ID: ${dupErr.rcId})` : '';
        const memPart = dupErr.memberId ? ` [Member ID: ${dupErr.memberId}]` : '';
        const reason = `Duplicate UID: ${hofName} ka Ration Card kahi aur bana hua hai${rcPart}${memPart}`;
        setStatus(`❌ Duplicate HOF${rcPart} — Auto-rejecting...`);
        const rejRes = await new Promise((resolve) => {
          safeSendMessage({ type: 'REJECT_APP', id: app.id, reason }, resolve, 12000);
        });
        if (rejRes && rejRes.success) {
          setStatus(`❌ Rejected & Refunded: Kahi aur bana hai${rcPart}`);
        } else {
          setStatus(`⚠️ Duplicate HOF${rcPart} — Reject API error: ${(rejRes && rejRes.message) || 'check portal'}`);
        }
        setActiveApp(null);
        renderBody();
        await sleep(1200);
        await navigateToSmartPdsHome();
        setTimeout(() => pollDashboardForNewApp(), 2000);
        return;
      }

      if (movedNext) {
        setStatus('Waiting for Address Details page...');
        const arrived = await waitForCondition(() => isAddressDetailsPage(), 8000, 250);
        if (arrived) {
          await sleep(700);
          isStepRunning = false;
          autoFilledAddressKey = `${app.id}:${detectSmartPdsAppNo() || 'new'}`;
          await fillStep2Address(app);
          return;
        }
      }
    } finally {
      isStepRunning = false;
    }
  }

  async function fillStep2Address(app) {
    if (isStepRunning) return;
    isStepRunning = true;
    try {
      const a = app.address || {};
      let filled = 0;

      if (fillSelect(['Choose address type'], a.address_type || 'Rural', 0)) filled++;
      if (fillText(['House No'], a.house_no || '0', 0)) filled++;
      if (fillText(['Street/Road/Lane', 'Street'], a.street || a.village, 0)) filled++;
      if (a.landmark) fillText(['Landmark'], a.landmark, 0);
      if (a.ward_no) fillText(['Ward No'], a.ward_no, 0);
      if (fillText(['Area/Locality/Sector', 'Area'], a.area || a.sub_district, 0)) filled++;
      if (fillText(['Post Office'], a.post_office, 0)) filled++;
      if (fillText(['PIN Code'], a.pincode, 0)) filled++;
      fillSelect(['State'], a.state || 'Bihar', 0);

      setStatus('Selecting District -> Sub-district -> Village...');
      if (await waitAndFillSelect(['District'], a.district, 0, 6000)) {
        filled++;
        await sleep(500);
        if (await waitAndFillSelect(['Sub-district/Tehsil', 'Sub-district'], a.sub_district, 0, 7000)) {
          filled++;
          await sleep(600);
          if (await waitAndFillSelect(['Village/Town/City', 'Village'], a.village, 0, 7000)) {
            filled++;
          }
        }
      }

      if (a.gram_panchayat) fillText(['Gram Panchayat'], a.gram_panchayat, 0);
      if (a.same_as_present !== false) {
        await sleep(400);
        setCheckboxByLabel(['Present Residence Address'], true);
        await sleep(500);
      }

      setStatus(`Step 2 Address filled (${filled} fields).`);
      const movedNext = await clickSaveThenNext(false, 2000);
      if (movedNext) {
        setStatus('Waiting for Member List page...');
        const arrived = await waitForCondition(() => isMemberListPage(), 8000, 250);
        if (arrived) {
          await sleep(700);
          isStepRunning = false;
          await handleMemberListAuto(app);
          return;
        }
      }
    } finally {
      isStepRunning = false;
    }
  }

  async function fillMember(app, idx) {
    if (isStepRunning) return;
    const list = Array.isArray(app.members) ? app.members : [];
    const m = list[idx];
    if (!m) {
      setStatus('Member not found.');
      return;
    }

    isStepRunning = true;
    saveLastMemberIdx(app.id, idx);
    try {
      let filled = 0;
      if (fillText(['Full Name'], m.full_name)) filled++;
      if (fillText(["Father's Name", 'Father Name'], m.father_name)) filled++;
      if (fillText(["Mother's Name", 'Mother Name'], m.mother_name || 'Na')) filled++;
      if (fillSelect(['Gender'], m.gender)) filled++;
      await sleep(450); // Let SmartPDS reload/filter Relationship options for selected Gender
      if (await fillRelationship(m.relationship, 4500)) filled++;
      if (fillText(['DOB', 'Date of Birth'], m.dob)) {
        filled++;
        await sleep(150);
        closeDatepicker();
      }
      await sleep(350); // Let SmartPDS evaluate age (adult vs minor fields)
      if (fillSelect(['Marital Status'], m.marital_status || 'Unmarried')) filled++;
      await sleep(250);
      let spouseName = String(m.spouse_name || '').trim();
      if (!spouseName && norm(m.marital_status) === 'married' && (norm(m.relationship) === 'husband' || norm(m.relationship) === 'wife')) {
        spouseName = String(app.hof_name || (app.hof && app.hof.full_name) || '').trim();
      }
      if (spouseName) fillText(['Spouse Name'], spouseName);
      if (fillAadhaarField(m.aadhaar_no)) filled++;
      setCheckboxByLabel(['consent to the use of my aadhaar', 'aadhaar for identity verification'], true);
      fillSelect(['Nationality'], m.nationality || 'Indian');
      if (fillText(['Phone Number'], m.phone_no || app.hof_mobile)) filled++;

      // Adult occupation fields (silently skipped if minor form hides them)
      fillSelect(['Occupation status', 'Occupation'], m.occupation || 'LABOUR');
      fillSelect(['Qualification'], m.qualification || '8th Pass');
      if (m.annual_income) fillText(['Annual income'], m.annual_income);
      setRadioByLabel(['Is PAN Number Available'], m.pan_available || 'No');

      setRadioByLabel(['MGNREGA Status'], m.mgnrega || 'No');
      setRadioByLabel(['Critical Illness'], m.critical_illness || 'No');
      setRadioByLabel(['Disability'], m.disability || 'No');

      let filesOk = 0;
      const notes = [];
      const usedInputs = new Set();
      const d = app.documents || {};
      const memPhotoUrl = m.photo_url || d.family_photo || d.hof_photo || '';
      const mergedDocUrl = d.merged_doc || d.address_proof || d.hof_caste_doc || '';
      const memAadhaarDocUrl = m.aadhaar_doc_url || mergedDocUrl;
      const memBirthDocUrl = m.birth_cert_doc_url || memAadhaarDocUrl || mergedDocUrl;

      if (memPhotoUrl) {
        setStatus(`Uploading Member #${idx + 1} photo...`);
        const r1 = await attachFileByLabel(['Upload photograph', 'Upload Photo', 'Open Camera'], memPhotoUrl, {
          kind: 'photo',
          fallbackIndex: 0,
          usedInputs
        });
        if (r1.ok) filesOk++; else notes.push('Photo:' + r1.reason);
        await sleep(600);
      }
      if (memAadhaarDocUrl) {
        setStatus(`Uploading Member #${idx + 1} Aadhaar...`);
        const r2 = await attachFileByLabel(['Aadhaar Card Document', 'Aadhaar Document'], memAadhaarDocUrl, {
          kind: 'doc',
          fallbackIndex: 1,
          usedInputs
        });
        if (r2.ok) filesOk++; else notes.push('Aadhaar:' + r2.reason);
        await sleep(600);
      }
      if (memBirthDocUrl) {
        setStatus(`Uploading Member #${idx + 1} Birth Cert...`);
        const r3 = await attachFileByLabel(['Birth Certificate'], memBirthDocUrl, {
          kind: 'doc',
          fallbackIndex: 2,
          usedInputs
        });
        if (r3.ok) filesOk++; else notes.push('Birth:' + r3.reason);
        await sleep(500);
      }

      closeDatepicker();
      // Re-verify Relationship + Aadhaar + Consent + Photo in case React re-rendered after DOB/uploads
      const relSelNow = findRelationshipSelect();
      if (m.relationship && (!relSelNow || relSelNow.selectedIndex <= 0)) {
        await fillRelationship(m.relationship, 2500);
      }
      if (m.aadhaar_no) fillAadhaarField(m.aadhaar_no);
      setCheckboxByLabel(['consent to the use of my aadhaar', 'aadhaar for identity verification'], true);
      if (memPhotoUrl && !isPhotoUploaded()) {
        await attachFileByLabel(['Upload photograph', 'Upload Photo', 'Open Camera'], memPhotoUrl, {
          kind: 'photo',
          fallbackIndex: 0
        });
      }
      setStatus(`Member #${idx + 1} filled (${filled} fields, ${filesOk} files). Saving -> Next...`);
      const movedNext = await clickSaveThenNext(true, 2500);

      const dupErr = lastDuplicateUidError || detectDuplicateUidError();
      if (dupErr) {
        const rcPart = dupErr.rcId ? ` (RC ID: ${dupErr.rcId})` : '';
        const memPart = dupErr.memberId ? ` [Member ID: ${dupErr.memberId}]` : '';
        const skipNote = `${m.full_name} (${m.relationship || 'Member'}) skipped — kahi aur Ration Card me juda hua hai${rcPart}${memPart}`;
        addSkippedMember(idx, skipNote);
        renderBody();
        setStatus(`⚠️ Skipped ${m.full_name} (kahi aur juda hua hai${rcPart}) -> Going Back...`);
        await sleep(1000);
        const backBtn = findBackButton();
        if (backBtn) {
          backBtn.scrollIntoView({ block: 'center' });
          backBtn.click();
          let backOk = await waitForCondition(() => isMemberListPage(), 3500, 200);
          if (!backOk) {
            await clickAnyConfirmOkModal(1200);
            backOk = await waitForCondition(() => isMemberListPage(), 3000, 200);
          }
          if (backOk) {
            setStatus(`⚠️ ${m.full_name} skipped${rcPart}. Continuing remaining members...`);
          }
        }
        return;
      }

      setStatus(`Member #${idx + 1} (${m.full_name}) ${movedNext ? 'saved & Next clicked' : 'saved'} (${filled} fields, ${filesOk} files)${notes.length ? ' [' + notes.join(', ') + ']' : ''}.`);
    } finally {
      isStepRunning = false;
      setTimeout(scheduleAutoHandleMemberList, 1200);
    }
  }

  async function selectFpsDealer(labelPatterns, dealerQuery, timeoutMs = 5000) {
    const query = norm(dealerQuery || '');
    const tokens = query ? query.split(' ').filter((w) => w.length >= 2) : [];
    const matchesDealer = (text) => {
      const t = norm(text);
      if (!t || t === 'select') return false;
      if (!tokens.length) return true;
      return t.includes(query) || tokens.every((w) => t.includes(w));
    };

    const start = Date.now();
    let lastReason = 'fps_control_not_found';

    while (Date.now() - start < timeoutMs) {
      // 1. Try native <select> first
      const nativeSelects = findControlsByLabel(labelPatterns, 'select');
      if (nativeSelects[0]) {
        const sel = nativeSelects[0];
        const opts = Array.from(sel.options || []);
        if (opts.length > 1) {
          if (query) {
            const hit = opts.find((o) => matchesDealer(o.textContent));
            if (hit) {
              sel.focus();
              sel.selectedIndex = opts.indexOf(hit);
              setNativeValue(sel, hit.value);
              sel.blur();
              return { ok: true, mode: 'select', chosen: hit.textContent.trim().slice(0, 35) };
            }
            return { ok: false, reason: `dealer "${dealerQuery}" not in select` };
          }
          if (!sel.value || sel.selectedIndex <= 0) {
            sel.focus();
            sel.selectedIndex = 1;
            setNativeValue(sel, opts[1].value);
            sel.blur();
            return { ok: true, mode: 'select-first' };
          }
          return { ok: true, mode: 'already-set' };
        }
        lastReason = 'waiting_select_options';
        await sleep(350);
        continue;
      }

      // 2. Custom React / MUI / Ant dropdown (multi-line box with down chevron)
      const labels = Array.from(document.querySelectorAll('label, p, div, span'))
        .filter((el) => !insideWidget(el) && el.children.length <= 2 && el.textContent && el.textContent.trim().length < 80);

      let trigger = null;
      for (const lbl of labels) {
        if (!matchAnyPattern(lbl.textContent, labelPatterns)) continue;
        let box = lbl.parentElement;
        for (let d = 0; d < 3 && box; d++, box = box.parentElement) {
          const cand = box.querySelector('[role="combobox"], [role="button"], button, [aria-haspopup="listbox"], [tabindex="0"]');
          if (cand && !insideWidget(cand) && isVisible(cand)) {
            trigger = cand;
            break;
          }
          const selectBox = Array.from(box.querySelectorAll('div, span'))
            .filter((el) => !insideWidget(el) && isVisible(el) && el !== lbl && norm(el.textContent) === 'select')
            .pop();
          if (selectBox) {
            trigger = selectBox.parentElement && selectBox.parentElement !== box ? selectBox.parentElement : selectBox;
            break;
          }
        }
        if (trigger) break;
      }

      if (!trigger) {
        lastReason = 'fps_control_not_found';
        await sleep(350);
        continue;
      }

      // If no specific dealer requested and trigger already has a selected dealer name, keep it
      if (!query && norm(trigger.textContent) && norm(trigger.textContent) !== 'select') {
        return { ok: true, mode: 'already-set' };
      }

      // Open dropdown menu
      trigger.focus();
      trigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
      trigger.click();
      await sleep(450);

      const optNodes = Array.from(document.querySelectorAll('[role="option"], [role="listbox"] li, ul[role="listbox"] > *, [class*="MenuItem"], [class*="option"]'))
        .filter((el) => !insideWidget(el) && isVisible(el) && el.textContent && el.textContent.trim().length > 2);

      const hit = query
        ? optNodes.find((el) => matchesDealer(el.textContent))
        : optNodes.find((el) => norm(el.textContent) !== 'select');

      if (hit) {
        hit.scrollIntoView({ block: 'nearest' });
        hit.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        hit.click();
        await sleep(250);
        return { ok: true, mode: 'custom', chosen: hit.textContent.trim().slice(0, 35) };
      }

      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', keyCode: 27, bubbles: true }));
      lastReason = query ? `dealer "${dealerQuery}" not found` : 'no_options';
      await sleep(400);
    }

    return { ok: false, reason: lastReason };
  }

  async function fillStep4Common(app) {
    if (isStepRunning) return;
    isStepRunning = true;
    try {
      const c = app.common || {};
      const d = app.documents || {};
      let filled = 0;
      const notes = [];

      if (fillSelect(['Gas Connection Status'], c.gas_status || 'No')) filled++;
      if (fillSelect(['Do you want to add a Bank Details'], c.bank_add || 'No')) filled++;
      if (c.bank_add === 'Yes') {
        await sleep(300);
        if (c.bank_name) fillSelect(['Bank Name'], c.bank_name);
        if (c.branch_name) fillSelect(['Branch Name'], c.branch_name);
        if (c.account_no) fillText(['Bank Account Number'], c.account_no);
        if (c.ifsc) fillSelect(['IFSC Code'], c.ifsc) || fillText(['IFSC Code'], c.ifsc);
      }
      if (fillSelect(['Do you want to add a Nominee'], c.nominee_add || 'No')) filled++;

      // FPS Mapping (Dealer) - waits up to 5s for options to load, supports native <select> and custom React dropdown
      setStatus('Selecting FPS Mapping dealer...');
      const fpsRes1 = await selectFpsDealer(['FPS Mapping (Recommended)-1', 'FPS Mapping Recommended 1'], c.fps_1 || '', 5000);
      if (fpsRes1.ok) {
        filled++;
      } else {
        notes.push('FPS1:' + fpsRes1.reason);
      }
      if (c.fps_2) {
        const fpsRes2 = await selectFpsDealer(['FPS Mapping (Recommended)-2', 'FPS Mapping Recommended 2'], c.fps_2, 3500);
        if (fpsRes2.ok) filled++; else notes.push('FPS2:' + fpsRes2.reason);
      }

      setRadioByLabel(['Does Family Own Four Wheeler'], c.nfsa_four_wheeler || 'No');
      setRadioByLabel(['Does Family Own AC/TV'], c.nfsa_ac_tv || 'No');
      setRadioByLabel(['Does Family Own a Plot'], c.nfsa_plot_100 || 'No');
      setRadioByLabel(['one room with kutcha'], c.nfsa_kutcha_room || 'No');

      let filesOk = 0;
      const usedInputs = new Set();
      const mergedDocUrl = d.merged_doc || d.address_proof || d.hof_caste_doc || '';
      const addrDocUrl = d.address_proof || mergedDocUrl;
      const famPhotoUrl = d.family_photo || d.hof_photo || '';

      if (addrDocUrl) {
        setStatus('Uploading Address Proof...');
        const r1 = await attachFileByLabel(['Address Proof'], addrDocUrl, {
          kind: 'doc',
          fallbackIndex: 0,
          usedInputs
        });
        if (r1.ok) filesOk++; else notes.push('Addr:' + r1.reason);
        await sleep(600);
      }
      if (famPhotoUrl) {
        setStatus('Uploading Family photograph...');
        const r2 = await attachFileByLabel(['Family photograph', 'Family photo'], famPhotoUrl, {
          kind: 'doc',
          fallbackIndex: 1,
          usedInputs
        });
        if (r2.ok) filesOk++; else notes.push('FamPhoto:' + r2.reason);
        await sleep(600);
      }
      if (mergedDocUrl) {
        // Upload merged document to any remaining unused enclosure document inputs (e.g. Income / Residence / Other)
        const extraDocInputs = Array.from(document.querySelectorAll('input[type="file"]'))
          .filter((f) => !insideWidget(f) && !f.disabled && !usedInputs.has(f));
        for (let ei = 0; ei < extraDocInputs.length; ei++) {
          const rExtra = await attachFileByLabel(['Income', 'Residence', 'Aadhaar', 'Document', 'Enclosure'], mergedDocUrl, {
            kind: 'doc',
            fallbackIndex: 0,
            usedInputs
          });
          if (rExtra.ok) filesOk++;
          await sleep(500);
        }
      }

      setStatus(`Step 4 Common filled (${filled} fields, ${filesOk} files)${notes.length ? ' [' + notes.join(', ') + ']' : ''}.`);
      const movedNext = await clickSaveThenNext(false, 2500);
      if (movedNext && autoPilotEnabled) {
        setStatus('Waiting for Final Preview (Save Application)...');
        const arrived = await waitForCondition(() => isPreviewSavePage(), 8000, 250);
        if (arrived) {
          await sleep(800);
          isStepRunning = false;
          autoSavedPreviewKey = `${app.id}:${detectSmartPdsAppNo() || lastCapturedRcNo || 'preview'}`;
          await handlePreviewSaveAuto(app);
          return;
        }
      }
    } finally {
      isStepRunning = false;
    }
  }

  function detectSmartPdsAppNo() {
    const text = getPageTextWithoutWidget();
    const explicit = text.match(/Application\s+(?:Number|No\.?)\s*[:#-]?\s*(RC20\d{10,20})/i);
    if (explicit) return explicit[1].toUpperCase();
    const cleaned = text
      .replace(/duplicate\s+uid[\s\S]{0,320}/gi, ' ')
      .replace(/already\s+registered\s+under\s+rc[\s\S]{0,160}/gi, ' ');
    const m = cleaned.match(/\bRC20\d{10,20}\b/i);
    return m ? m[0].toUpperCase() : '';
  }

  // ==================== FLOATING DRAWER UI ====================

  let statusEl = null;
  let bodyEl = null;
  let autoBtnEl = null;
  let fabDotEl = null;

  function setStatus(msg) {
    if (statusEl) statusEl.textContent = msg;
    const s = String(msg || '');
    if (s && s !== lastStatusForProgress && !/Stay Logged In|Watching for new data|Stuck on|still stuck/i.test(s)) {
      lastStatusForProgress = s;
      markProgress();
    }
  }

  function updateAutoPilotUi() {
    if (autoBtnEl) {
      autoBtnEl.textContent = autoPilotEnabled ? '🤖 Auto-Pilot: ON' : '⏸ Auto-Pilot: OFF';
      autoBtnEl.style.background = autoPilotEnabled ? '#059669' : '#64748b';
    }
    if (fabDotEl) {
      fabDotEl.textContent = autoPilotEnabled ? 'AUTO' : 'OFF';
      fabDotEl.style.background = autoPilotEnabled ? '#10b981' : '#64748b';
    }
  }

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' })[c]);
  }

  function renderBody() {
    if (!bodyEl) return;

    if (!activeApp) {
      if (!queue.length) {
        bodyEl.innerHTML = `<div style="padding:18px;text-align:center;color:#64748b;font-size:12px;">No pending Ration Card applications.<br>${autoPilotEnabled ? '<span style="color:#059669;font-weight:700;">🤖 Auto-Pilot watching every 5s...</span>' : 'Click <b>Refresh</b> to check queue.'}</div>`;
        return;
      }
      bodyEl.innerHTML = queue.map((item) => `
        <button type="button" class="wb-item" data-id="${esc(item.id)}" style="display:block;width:100%;text-align:left;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <strong style="font-size:12.5px;color:#0f172a;">${esc(item.hof_name)}</strong>
            <span class="wb-tag">${esc(item.status)}</span>
          </div>
          <div style="font-size:11px;color:#475569;margin-top:2px;font-family:monospace;">${esc(item.hof_aadhaar)} · ${esc(item.app_ref)}</div>
          <div style="font-size:11px;color:#64748b;margin-top:2px;">${esc(item.district)} / ${esc(item.sub_district)} · ${(item.members?.length || 0) + 1} members</div>
        </button>
      `).join('');
      return;
    }

    const detectedRc = detectSmartPdsAppNo() || lastCapturedRcNo;
    if (detectedRc) setCapturedRcNo(detectedRc);
    const members = Array.isArray(activeApp.members) ? activeApp.members : [];
    const memberBtns = members.map((m, idx) => {
      const isSkipped = skippedMemberIndexes.has(idx);
      const badge = isSkipped ? ' <span style="color:#b45309;font-size:10px;font-weight:800;">[SKIPPED - DUP RC]</span>' : '';
      return `<button type="button" class="wb-btn wb-btn-sub" data-fill-member="${idx}" style="${isSkipped ? 'background:#fffbeb;border-color:#f59e0b;color:#92400e;' : ''}">Fill Member #${idx + 1}: ${esc(m.full_name)} (${esc(m.relationship)})${badge}</button>`;
    }).join('');
    const skippedBox = skippedMemberNotes.length
      ? `<div style="background:#fffbeb;border:1px solid #f59e0b;border-radius:8px;padding:7px 9px;margin-top:8px;font-size:10.5px;color:#92400e;line-height:1.35;">
           <div style="font-weight:800;margin-bottom:2px;">⚠️ Skipped Duplicate Member(s):</div>
           ${skippedMemberNotes.map((n) => `<div>• ${esc(n)}</div>`).join('')}
         </div>`
      : '';

    bodyEl.innerHTML = `
      <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:10px;margin-bottom:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <strong style="font-size:13px;color:#1e3a8a;">${esc(activeApp.hof_name)}</strong>
          <button type="button" id="wbBackQueue" style="border:0;background:transparent;color:#2563eb;font-size:11px;font-weight:700;cursor:pointer;">&larr; Queue</button>
        </div>
        <div style="font-size:11px;color:#334155;font-family:monospace;margin-top:2px;">${esc(activeApp.hof_aadhaar)} · ${esc(activeApp.hof_mobile)}</div>
        <div style="font-size:11px;color:#475569;">${esc(activeApp.district)} · ${esc(activeApp.sub_district)} · ${esc(activeApp.village)}</div>
      </div>

      <div style="display:flex;flex-direction:column;gap:6px;">
        <button type="button" class="wb-btn wb-btn-primary" id="wbFillStep1">1. Fill HOF Details + Docs</button>
        <button type="button" class="wb-btn wb-btn-primary" id="wbFillStep2">2. Fill Address Details (Auto)</button>
        ${memberBtns || '<div style="font-size:11px;color:#64748b;text-align:center;padding:4px;">No extra family members</div>'}
        <button type="button" class="wb-btn wb-btn-primary" id="wbFillStep4">4. Fill Common Details (Auto)</button>
      </div>
      ${skippedBox}

      <div style="margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0;">
        <label style="display:block;font-size:10.5px;font-weight:700;color:#475569;margin-bottom:4px;">SMARTPDS APPLICATION NO</label>
        <input id="wbRcNoInp" type="text" value="${esc(detectedRc || activeApp.smartpds_app_no || '')}" placeholder="RC2026..." style="width:100%;padding:6px 8px;border:1px solid #cbd5e1;border-radius:7px;font-family:monospace;font-size:12px;margin-bottom:7px;">
        <div style="display:flex;gap:6px;">
          <button type="button" class="wb-btn wb-btn-green" id="wbMarkDone" style="flex:1;">Mark Completed</button>
          <button type="button" class="wb-btn wb-btn-red" id="wbMarkReject">Reject</button>
        </div>
      </div>
    `;
  }

  function handleDrawerBodyClick(e) {
    e.stopPropagation();
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const itemEl = target.closest('.wb-item');
    if (itemEl) {
      const idStr = String(itemEl.getAttribute('data-id') || '').trim();
      const picked = queue.find((x) => String(x.id) === idStr) || null;
      if (!picked) {
        setStatus('Item not found — click Refresh');
        return;
      }
      autoStartedAppIds.add(String(picked.id));
      setActiveApp(picked);
      setStatus(`Selected ${activeApp.hof_name} (${activeApp.app_ref})`);
      renderBody();
      safeSendMessage({ type: 'START_APP', id: activeApp.id }, (res) => {
        if (res && res.invalidated) {
          setStatus('Extension reloaded — Refresh (F5) this page!');
        }
      }, 6000);
      triggerAllAutoChecks();
      return;
    }

    if (target.closest('#wbBackQueue')) {
      setActiveApp(null);
      renderBody();
      return;
    }
    if (target.closest('#wbReloadPageBtn')) {
      window.location.reload();
      return;
    }
    if (!activeApp) return;

    if (target.closest('#wbFillStep1')) {
      fillStep1Hof(activeApp);
      return;
    }
    if (target.closest('#wbFillStep2')) {
      fillStep2Address(activeApp);
      return;
    }
    if (target.closest('#wbFillStep4')) {
      fillStep4Common(activeApp);
      return;
    }
    const memBtn = target.closest('[data-fill-member]');
    if (memBtn) {
      fillMember(activeApp, parseInt(memBtn.getAttribute('data-fill-member'), 10));
      return;
    }
    if (target.closest('#wbMarkDone')) {
      const rcNo = (bodyEl.querySelector('#wbRcNoInp')?.value || '').trim() || detectSmartPdsAppNo();
      setStatus('Marking completed...');
      safeSendMessage({
        type: 'COMPLETE_APP',
        id: activeApp.id,
        smartpds_app_no: rcNo,
        remarks: buildCompletionRemarks('Submitted via Smart PDS Auto-Pilot')
      }, (res) => {
        if (res && res.success) {
          setStatus(`Completed! ${rcNo}`);
          setActiveApp(null);
          loadQueue();
        } else {
          setStatus((res && res.message) || 'Failed to mark completed');
        }
      }, 10000);
      return;
    }
    if (target.closest('#wbMarkReject')) {
      const reason = prompt('Enter rejection reason:', 'Document mismatch / invalid details');
      if (!reason) return;
      setStatus('Rejecting...');
      safeSendMessage({ type: 'REJECT_APP', id: activeApp.id, reason }, (res) => {
        if (res && res.success) {
          setStatus('Rejected & refunded. Returning to Home...');
          setActiveApp(null);
          loadQueue();
          if (!isRcDashboardPage()) {
            navigateToSmartPdsHome();
          }
        } else {
          setStatus((res && res.message) || 'Reject failed');
        }
      }, 10000);
    }
  }

  let isLoadingQueue = false;
  function loadQueue(retryCount = 0) {
    if (isLoadingQueue && retryCount === 0) return;
    isLoadingQueue = true;
    setStatus('Loading queue...');
    safeSendMessage({ type: 'FETCH_QUEUE' }, (res) => {
      if (res && res.invalidated) {
        isLoadingQueue = false;
        setStatus('Extension reload hua — Refresh Page dabao');
        if (bodyEl) {
          bodyEl.innerHTML = `
            <div style="padding:14px;text-align:center;background:#fef3c7;border:1px solid #f59e0b;border-radius:10px;">
              <div style="font-size:12px;font-weight:700;color:#92400e;margin-bottom:8px;">Extension reload hua hai. Smart PDS page ko refresh karein.</div>
              <button type="button" id="wbReloadPageBtn" class="wb-btn wb-btn-primary" style="text-align:center;width:100%;">Refresh Page (F5)</button>
            </div>`;
        }
        return;
      }

      if (res && res.success) {
        isLoadingQueue = false;
        queue = Array.isArray(res.queue) ? res.queue : [];
        if (activeApp) {
          const fresh = queue.find((x) => String(x.id) === String(activeApp.id));
          if (fresh) {
            activeApp = fresh;
            try { sessionStorage.setItem(SESSION_APP_KEY, JSON.stringify(activeApp)); } catch (_) {}
          }
        }
        setStatus(`Queue ready: ${queue.length} pending`);
        renderBody();
        return;
      }

      if (retryCount < 1) {
        setTimeout(() => loadQueue(retryCount + 1), 600);
        return;
      }

      isLoadingQueue = false;
      if (!queue.length) {
        setStatus((res && res.message) ? res.message : 'Configure Worker Key in extension popup');
      } else {
        setStatus((res && res.message) ? res.message : 'Using cached queue (click Refresh)');
      }
      renderBody();
    }, 8000);
  }

  function mountWidget() {
    if (document.getElementById(ROOT_ID)) return;
    const root = document.createElement('div');
    root.id = ROOT_ID;
    root.innerHTML = `
      <style>
        #${ROOT_ID} { position: fixed; right: 16px; bottom: 16px; z-index: 2147483647; font-family: system-ui, -apple-system, sans-serif; }
        #${ROOT_ID} .wb-fab { background: linear-gradient(135deg, #0f172a, #1d4ed8); color: #fff; border: 2px solid #facc15; border-radius: 999px; padding: 9px 15px; font-weight: 800; font-size: 12.5px; cursor: pointer; box-shadow: 0 8px 24px rgba(15,23,42,0.35); display: flex; align-items: center; gap: 6px; }
        #${ROOT_ID} .wb-drawer { width: 330px; max-height: 82vh; background: #fff; border: 1px solid #cbd5e1; border-radius: 14px; box-shadow: 0 18px 40px rgba(15,23,42,0.28); overflow: hidden; display: none; flex-direction: column; }
        #${ROOT_ID} .wb-drawer.open { display: flex; }
        #${ROOT_ID} .wb-dhdr { background: linear-gradient(135deg, #0f172a, #1d4ed8); color: #fff; padding: 10px 12px; display: flex; align-items: center; justify-content: space-between; }
        #${ROOT_ID} .wb-dbody { padding: 10px 12px; overflow-y: auto; max-height: 62vh; }
        #${ROOT_ID} .wb-dfoot { background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 7px 12px; font-size: 11px; color: #334155; font-weight: 600; }
        #${ROOT_ID} .wb-item { border: 1px solid #e2e8f0; border-radius: 9px; padding: 8px 10px; margin-bottom: 7px; cursor: pointer; transition: all 0.15s; background: #fff; }
        #${ROOT_ID} .wb-item:hover { border-color: #3b82f6; background: #f8fafc; }
        #${ROOT_ID} .wb-tag { background: #fef3c7; color: #92400e; font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 999px; }
        #${ROOT_ID} .wb-btn { border: 0; border-radius: 8px; padding: 8px 10px; font-size: 12px; font-weight: 700; cursor: pointer; text-align: left; }
        #${ROOT_ID} .wb-btn-primary { background: #1d4ed8; color: #fff; }
        #${ROOT_ID} .wb-btn-primary:hover { background: #1e40af; }
        #${ROOT_ID} .wb-btn-sub { background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; }
        #${ROOT_ID} .wb-btn-sub:hover { background: #e2e8f0; }
        #${ROOT_ID} .wb-btn-green { background: #059669; color: #fff; text-align: center; }
        #${ROOT_ID} .wb-btn-red { background: #fee2e2; color: #b91c1c; text-align: center; }
      </style>
      <button type="button" class="wb-fab" id="wbFabBtn"><span>⚡</span><span>WB Ration Auto</span><span id="wbFabDot" style="font-size:9.5px;padding:1px 6px;border-radius:999px;background:#10b981;color:#fff;font-weight:800;">AUTO</span></button>
      <div class="wb-drawer" id="wbDrawer">
        <div class="wb-dhdr">
          <strong style="font-size:13px;">⚡ Welcome Bihar · Smart PDS <span style="opacity:.75;font-size:10px;">v3.1</span></strong>
          <div style="display:flex;gap:6px;">
            <button type="button" id="wbRefreshBtn" style="border:0;background:rgba(255,255,255,0.18);color:#fff;border-radius:6px;padding:3px 8px;font-size:11px;font-weight:700;cursor:pointer;">Refresh</button>
            <button type="button" id="wbCloseBtn" style="border:0;background:rgba(255,255,255,0.18);color:#fff;border-radius:6px;padding:3px 8px;font-size:11px;font-weight:700;cursor:pointer;">✕</button>
          </div>
        </div>
        <div style="background:#f1f5f9;border-bottom:1px solid #e2e8f0;padding:6px 12px;display:flex;align-items:center;justify-content:space-between;gap:8px;">
          <span style="font-size:11px;color:#475569;font-weight:700;">Hands-Free Mode</span>
          <button type="button" id="wbAutoPilotToggle" style="border:0;border-radius:999px;padding:4px 10px;font-size:11px;font-weight:800;color:#fff;background:#059669;cursor:pointer;">🤖 Auto-Pilot: ON</button>
        </div>
        <div class="wb-dbody" id="wbDrawerBody"></div>
        <div class="wb-dfoot" id="wbStatusLine">Ready</div>
      </div>
    `;
    document.body.appendChild(root);

    const fab = root.querySelector('#wbFabBtn');
    const drawer = root.querySelector('#wbDrawer');
    bodyEl = root.querySelector('#wbDrawerBody');
    statusEl = root.querySelector('#wbStatusLine');
    autoBtnEl = root.querySelector('#wbAutoPilotToggle');
    fabDotEl = root.querySelector('#wbFabDot');
    updateAutoPilotUi();

    // Single delegated listener on drawer body so innerHTML updates never lose clicks
    bodyEl.addEventListener('click', handleDrawerBodyClick);

    autoBtnEl.addEventListener('click', (e) => {
      e.stopPropagation();
      setAutoPilot(!autoPilotEnabled);
    });

    fab.addEventListener('click', (e) => {
      e.stopPropagation();
      drawer.classList.add('open');
      fab.style.display = 'none';
      renderBody();
      if (!queue.length) {
        loadQueue();
      }
    });
    root.querySelector('#wbCloseBtn').addEventListener('click', (e) => {
      e.stopPropagation();
      drawer.classList.remove('open');
      fab.style.display = 'flex';
    });
    root.querySelector('#wbRefreshBtn').addEventListener('click', (e) => {
      e.stopPropagation();
      autoStartedAppIds = new Set();
      loadQueue();
    });

    window.__WB_SMARTPDS_CLEANUP__ = () => {
      try { consentObserver.disconnect(); } catch (_) {}
      try { if (dashboardPollInterval) clearInterval(dashboardPollInterval); } catch (_) {}
      try { if (autoHofTimer) clearTimeout(autoHofTimer); } catch (_) {}
      try { if (autoAddrTimer) clearTimeout(autoAddrTimer); } catch (_) {}
      try { if (autoMemberTimer) clearTimeout(autoMemberTimer); } catch (_) {}
      try { if (autoAddMemberTimer) clearTimeout(autoAddMemberTimer); } catch (_) {}
      try { if (autoCommonTimer) clearTimeout(autoCommonTimer); } catch (_) {}
      try { if (autoPreviewTimer) clearTimeout(autoPreviewTimer); } catch (_) {}
      try { root.remove(); } catch (_) {}
    };
  }

  mountWidget();
})();
