const $ = (s) => document.querySelector(s);
const $$ = (s) => Array.from(document.querySelectorAll(s));

// Header scroll shadow (rAF-throttled) & mobile nav
let scrollTicking = false;
window.addEventListener('scroll', () => {
  if (scrollTicking) return;
  scrollTicking = true;
  requestAnimationFrame(() => {
    const header = $('#siteHeader');
    if (header) header.classList.toggle('scrolled', window.scrollY > 12);
    scrollTicking = false;
  });
}, { passive: true });

if ($('#menu')) {
  $('#menu').onclick = () => {
    const nav = $('#mainNav') || $('nav');
    $('#headerSearchForm')?.classList.remove('open');
    $('#searchToggleBtn')?.setAttribute('aria-expanded', 'false');
    const open = nav.classList.toggle('open');
    $('#menu').setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  $$('#mainNav a').forEach((a) => {
    a.addEventListener('click', () => {
      $('#mainNav')?.classList.remove('open');
      $('#menu')?.setAttribute('aria-expanded', 'false');
    });
  });
}

function openDialog(dlg) {
  if (!dlg) return;
  if (typeof dlg.showModal === 'function') {
    if (!dlg.open) dlg.showModal();
  } else {
    dlg.setAttribute('open', '');
    dlg.classList.add('dialog-open');
  }
}

function closeDialog(dlg) {
  if (!dlg) return;
  if (typeof dlg.close === 'function') {
    dlg.close();
  } else {
    dlg.removeAttribute('open');
    dlg.classList.remove('dialog-open');
  }
}

// Event-delegated Quote, Dialog & Lightbox triggers (works across AJAX reloads)
document.addEventListener('click', (e) => {
  const quoteBtn = e.target.closest('.quote');
  if (quoteBtn) {
    if (quoteBtn.tagName === 'A') e.preventDefault();
    $('#enquiry input[name=product]').dispatchEvent(new Event('input', { bubbles: true }));
    $('#enquiry input[name=product]').value = quoteBtn.dataset.product || '';
    const pidInput = $('#enquiry input[name=product_id]');
    if (pidInput) pidInput.value = quoteBtn.dataset.productId || '';
    if (!quoteBtn.dataset.keepQty) {
      if ($('#enquiry input[name=quantity]')) $('#enquiry input[name=quantity]').value = '';
      if ($('#enquiry input[name=gsm]')) $('#enquiry input[name=gsm]').value = '';
      if ($('#enquiry input[name=size]')) $('#enquiry input[name=size]').value = '';
    }
    const resEl = $('#enquiry .result');
    if (resEl) { resEl.textContent = ''; resEl.className = 'result'; }
    openDialog($('#enquiry'));
    return;
  }

  const dlgBtn = e.target.closest('[data-dialog]');
  if (dlgBtn) {
    if (dlgBtn.tagName === 'A') e.preventDefault();
    const dlg = document.getElementById(dlgBtn.dataset.dialog);
    const resEl = dlg?.querySelector('.result');
    if (resEl) { resEl.textContent = ''; resEl.className = 'result'; }
    openDialog(dlg);
    return;
  }

  const zoomLink = e.target.closest('.zoom');
  if (zoomLink) {
    e.preventDefault();
    const img = zoomLink.querySelector('img');
    openLightbox(zoomLink.href, zoomLink.dataset.caption || img?.alt || 'Application preview');
    return;
  }

  if (e.target.closest('#backToTop')) {
    e.preventDefault();
    if ('scrollBehavior' in document.documentElement.style) {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
      window.scrollTo(0, 0);
    }
  }
});

$$('dialog .close').forEach((btn) => {
  btn.onclick = () => closeDialog(btn.closest('dialog'));
});

$$('dialog').forEach((dlg) => {
  dlg.addEventListener('click', (e) => {
    if (e.target === dlg) closeDialog(dlg);
  });
});

// Google-Review Style Interactive Star Rating
const starCaption = $('#starCaption');
const reviewForm = $('#review form');
function syncStarCaption() {
  if (!reviewForm || !starCaption) return;
  const checked = reviewForm.querySelector('input[name="rating"]:checked');
  const lbl = checked ? reviewForm.querySelector(`label[for="${checked.id}"]`) : null;
  starCaption.textContent = lbl?.dataset.text || '5.0 · Excellent';
}
if (reviewForm) {
  reviewForm.addEventListener('change', (e) => {
    if (e.target.name === 'rating') syncStarCaption();
  });
  reviewForm.addEventListener('reset', () => {
    setTimeout(syncStarCaption, 0);
  });
}

document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  const openFallbackDlg = document.querySelector('dialog.dialog-open');
  if (openFallbackDlg) closeDialog(openFallbackDlg);
  if ($('#chat') && !$('#chat').hidden) $('#chat').hidden = true;
  $('#mainNav')?.classList.remove('open');
  $('#menu')?.setAttribute('aria-expanded', 'false');
  $('#headerSearchForm')?.classList.remove('open');
  $('#searchToggleBtn')?.setAttribute('aria-expanded', 'false');
});

// Live character counters for textareas with maxlength
const syncCharCount = (el) => {
  if (!el?.id) return;
  const counter = document.querySelector(`.char-count[data-for="${el.id}"]`);
  if (!counter) return;
  const max = el.getAttribute('maxlength') || '';
  const len = el.value.length;
  counter.textContent = max ? `${len} / ${max}` : `${len}`;
  counter.classList.toggle('near-limit', max && len >= (+max * 0.9));
};
document.addEventListener('input', (e) => {
  if (e.target?.matches?.('textarea[maxlength]')) syncCharCount(e.target);
});

// AJAX forms (Enquiry, Review, Contact) & Cross-browser validation highlight
$$('.ajax').forEach((form) => {
  form.addEventListener('invalid', (e) => {
    e.target?.classList?.add('is-invalid');
  }, true);
  form.addEventListener('input', (e) => {
    if (e.target?.classList?.contains('is-invalid') && e.target.checkValidity()) {
      e.target.classList.remove('is-invalid');
    }
  });
  form.addEventListener('reset', () => {
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    setTimeout(() => form.querySelectorAll('textarea[maxlength]').forEach(syncCharCount), 0);
  });
  const verification = form.querySelector('.email-check');
  const submit = form.querySelector('button[type="submit"]');
  const otp = verification?.querySelector('input');
  const resend = verification?.querySelector('.resend-code');
  function resetVerification() {
    if (!otp) return;
    otpCountdown(resend, 0);
    verification.hidden = true;
    otp.disabled = true;
    otp.value = '';
    submit.textContent = 'Send verification code';
  }
  form.addEventListener('reset', resetVerification);
  form.addEventListener('input', event => {
    if (otp && !otp.disabled && event.target !== otp) {
      resetVerification();
      form.querySelector('.result').textContent = 'Details changed. Request a new code.';
    }
  });
  resend?.addEventListener('click', () => {
    if (submit.disabled) return;
    // Request a fresh code without discarding the current verification step.
    otp.disabled = true;
    try { form.requestSubmit(); } finally { otp.disabled = false; }
  });

  form.onsubmit = async (e) => {
    e.preventDefault();
    if (submit?.disabled) return;
    const resEl = form.querySelector('.result');
    const submitBtn = form.querySelector('button[type="submit"], button:not([type])');
    resEl.className = 'result';
    resEl.textContent = 'Sending...';
    if (submitBtn) submitBtn.disabled = true;
    const sendingCode = otp?.disabled;
    if (resend) resend.disabled = true;
    try {
      const res = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'fetch' }
      });
      const data = await res.json();
      resEl.textContent = data.message || 'Done.';
      if (res.status === 202 && data.verification_required && otp) {
        verification.hidden = false;
        otp.disabled = false;
        otp.required = true;
        otp.focus();
        submit.textContent = 'Verify and submit enquiry';
        otp.value = '';
        otpCountdown(resend, data.resend_after);
        return;
      }
      if (sendingCode && resend && !verification.hidden) {
        otpCountdown(resend, data.retry_seconds || data.retry_after || 0);
      }
      resEl.className = 'result ' + (res.ok && data.ok ? 'is-ok' : 'is-err');
      if (res.ok && data.ok) {
        form.reset();
        const dlg = form.closest('dialog');
        if (dlg) {
          setTimeout(() => {
            if (dlg.open || dlg.classList.contains('dialog-open')) closeDialog(dlg);
            resEl.textContent = '';
            resEl.className = 'result';
          }, 1800);
        }
      }
    } catch {
      resEl.className = 'result is-err';
      resEl.textContent = 'Unable to submit. Please try again.';
    } finally {
      if (submitBtn) submitBtn.disabled = false;
      if (resend && !resend.dataset.until) resend.disabled = false;
    }
  };
});

// Lightbox
function openLightbox(src, alt) {
  const img = $('#lightbox img');
  img.src = src;
  img.alt = alt || 'Preview';
  openDialog($('#lightbox'));
}

// Chat assistant with safe rich formatting, typing indicator, quote actions & quick chips
const appendInlineFormatted = (parent, line) => {
  const parts = String(line || '').split(/(\*\*[^*]+\*\*)/g);
  parts.forEach((part) => {
    if (part.startsWith('**') && part.endsWith('**') && part.length > 4) {
      const strong = document.createElement('strong');
      strong.textContent = part.slice(2, -2);
      parent.appendChild(strong);
    } else if (part) {
      parent.appendChild(document.createTextNode(part));
    }
  });
};

const renderChatFormatted = (container, text) => {
  const blocks = String(text || '').replace(/\r\n/g, '\n').split(/\n{2,}/);
  blocks.forEach((block) => {
    const lines = block.split('\n').filter((l) => l.trim() !== '');
    if (!lines.length) return;
    const isList = lines.every((l) => /^[-•]\s+/.test(l.trim()));
    if (isList) {
      const ul = document.createElement('ul');
      ul.className = 'chat-ul';
      lines.forEach((l) => {
        const li = document.createElement('li');
        appendInlineFormatted(li, l.trim().replace(/^[-•]\s+/, ''));
        ul.appendChild(li);
      });
      container.appendChild(ul);
    } else {
      const p = document.createElement('p');
      p.className = 'chat-p';
      lines.forEach((l, idx) => {
        if (/^[-•]\s+/.test(l.trim())) {
          if (idx > 0) p.appendChild(document.createElement('br'));
          p.appendChild(document.createTextNode('• '));
          appendInlineFormatted(p, l.trim().replace(/^[-•]\s+/, ''));
        } else {
          if (idx > 0) p.appendChild(document.createElement('br'));
          appendInlineFormatted(p, l);
        }
      });
      container.appendChild(p);
    }
  });
};

const appendChatMsg = (text, who, links = [], quoteProduct = null) => {
  const box = $('#messages');
  if (!box) return;
  const div = document.createElement('div');
  div.className = 'msg ' + who;
  if (who === 'bot') {
    renderChatFormatted(div, text);
  } else {
    div.textContent = text;
  }
  if ((links && links.length) || quoteProduct) {
    const linkRow = document.createElement('div');
    linkRow.className = 'msg-links';
    if (quoteProduct && quoteProduct.name) {
      const qBtn = document.createElement('button');
      qBtn.type = 'button';
      qBtn.className = 'msg-link msg-link-primary quote';
      qBtn.dataset.product = quoteProduct.name;
      qBtn.dataset.productId = quoteProduct.id || '';
      qBtn.textContent = 'Request Quote →';
      linkRow.appendChild(qBtn);
    }
    (links || []).forEach((lk) => {
      if (lk.url === '#quote') {
        const qBtn = document.createElement('button');
        qBtn.type = 'button';
        qBtn.className = 'msg-link msg-link-primary quote';
        qBtn.dataset.product = '';
        qBtn.textContent = lk.label;
        linkRow.appendChild(qBtn);
        return;
      }
      const a = document.createElement('a');
      a.className = 'msg-link';
      a.href = lk.url;
      a.textContent = lk.label;
      linkRow.appendChild(a);
    });
    div.appendChild(linkRow);
  }
  box.appendChild(div);
  box.scrollTop = box.scrollHeight;
};

if ($('#chatToggle')) {
  let chatBusy = false;
  let chatProduct = '';
  let chatVersion = 0;
  $('#chatToggle').onclick = () => {
    $('#chat').hidden = !$('#chat').hidden;
    if (!$('#chat').hidden) $('#chatForm input[name=question]')?.focus();
  };
  $('#chatClose').onclick = () => { $('#chat').hidden = true; };
  $('#chatClear')?.addEventListener('click', () => {
    const box = $('#messages');
    if (!box) return;
    box.innerHTML = '';
    chatVersion++;
    chatProduct = '';
    appendChatMsg('**Welcome to SMART Tarpaulin!**\nWhat would you like to cover? I can help you compare products, check listed prices or request a quote.', 'bot');
  });

  const sendChatQuestion = async (questionText) => {
    const form = $('#chatForm');
    const q = (questionText || '').trim();
    if (!q || !form || chatBusy) return;
    chatBusy = true;
    const sendBtn = form.querySelector('button[type="submit"], button');
    if (sendBtn) sendBtn.disabled = true;
    appendChatMsg(q, 'user');
    form.question.value = '';

    const box = $('#messages');
    const typing = document.createElement('div');
    typing.className = 'msg bot chat-typing';
    typing.innerHTML = '<span></span><span></span><span></span>';
    box?.appendChild(typing);
    if (box) box.scrollTop = box.scrollHeight;

    const fd = new FormData(form);
    fd.set('question', q);
    fd.set('product_context', chatProduct);
    const version = chatVersion;
    try {
      const r = await fetch('api/chat.php', {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'fetch' }
      });
      const j = await r.json();
      typing.remove();
      if (version !== chatVersion) return;
      if (j.ok) chatProduct = j.quote_product?.id || '';
      appendChatMsg(j.message || 'Please contact our team for details.', 'bot', j.links || [], j.quote_product || null);
    } catch {
      typing.remove();
      appendChatMsg('Unable to reach the assistant right now. Please contact our team directly.', 'bot');
    } finally {
      chatBusy = false;
      if (sendBtn) sendBtn.disabled = false;
      form.question?.focus();
    }
  };

  $('#chatForm').onsubmit = (e) => {
    e.preventDefault();
    sendChatQuestion(e.target.question.value);
  };

  $$('#chatChips .chat-chip').forEach((chip) => {
    chip.onclick = () => sendChatQuestion(chip.dataset.q || chip.textContent);
  });
}

// Keep manual pauses separate from temporary pauses while the hero is out of view.
const heroVideo = $('#heroVideo');
if (heroVideo) {
  const toggle = $('#heroToggle');
  const film = $('#film');
  const player = film.querySelector('video');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const source = matchMedia('(max-width: 768px)').matches
    ? heroVideo.dataset.mobile : heroVideo.dataset.desktop;
  let enabled = !motion.matches && !navigator.connection?.saveData;
  let visible = true;

  function updateToggle() {
    const playing = !heroVideo.paused;
    toggle.classList.toggle('playing', playing);
    toggle.setAttribute('aria-label', playing ? 'Pause background video' : 'Play background video');
  }

  function syncPlayback() {
    if (!enabled || !visible || document.hidden || film.open) {
      heroVideo.pause();
      return;
    }
    if (!heroVideo.src) heroVideo.src = source;
    heroVideo.muted = true;
    heroVideo.play().catch(updateToggle);
  }

  toggle.hidden = false;
  toggle.addEventListener('click', () => {
    enabled = heroVideo.paused;
    syncPlayback();
  });
  heroVideo.addEventListener('play', updateToggle);
  heroVideo.addEventListener('pause', updateToggle);
  heroVideo.addEventListener('error', () => { toggle.hidden = true; });
  document.addEventListener('visibilitychange', syncPlayback);
  motion.addEventListener?.('change', () => {
    if (motion.matches) {
      enabled = false;
      syncPlayback();
    }
  });
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(([entry]) => {
      visible = entry.isIntersecting;
      syncPlayback();
    });
    observer.observe(heroVideo);
  }
  $('#watchFilm').addEventListener('click', () => {
    heroVideo.pause();
    if (!player.src) player.src = source;
    player.play().catch(() => {});
  });
  film.addEventListener('close', () => {
    player.pause();
    syncPlayback();
  });
  syncPlayback();
}

// Home Applications Inspiration Carousel (auto-slides all gallery images)
const inspTrack = $('#inspTrack');
if (inspTrack) {
  let inspIdx = 0;
  let inspTimer = null;
  const total = inspTrack.children.length;
  const sliderBox = inspTrack.parentElement;

  const getStepAndMax = () => {
    const first = inspTrack.firstElementChild;
    const step = (first ? first.offsetWidth : 320) + 20;
    const boxW = sliderBox ? sliderBox.clientWidth : 640;
    const visible = Math.max(1, Math.floor(boxW / step));
    const maxIdx = Math.max(0, total - visible);
    return { step, maxIdx };
  };

  const applyInsp = () => {
    const { step, maxIdx } = getStepAndMax();
    if (inspIdx > maxIdx) inspIdx = 0;
    inspTrack.style.transform = `translateX(-${inspIdx * step}px)`;
  };

  const moveInsp = (delta) => {
    const { maxIdx } = getStepAndMax();
    if (maxIdx === 0) return;
    inspIdx = (inspIdx + delta + maxIdx + 1) % (maxIdx + 1);
    applyInsp();
  };

  const stopInspAuto = () => {
    if (inspTimer) {
      clearInterval(inspTimer);
      inspTimer = null;
    }
  };

  const startInspAuto = () => {
    stopInspAuto();
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || total <= 1) return;
    inspTimer = setInterval(() => {
      if (!document.hidden) moveInsp(1);
    }, 3000);
  };

  $('#inspPrev')?.addEventListener('click', () => { moveInsp(-1); startInspAuto(); });
  $('#inspNext')?.addEventListener('click', () => { moveInsp(1); startInspAuto(); });

  const inspSec = inspTrack.closest('.inspire-sec');
  inspSec?.addEventListener('mouseenter', stopInspAuto);
  inspSec?.addEventListener('mouseleave', startInspAuto);
  inspSec?.addEventListener('focusin', stopInspAuto);
  inspSec?.addEventListener('focusout', startInspAuto);

  let touchStartX = 0;
  inspTrack.addEventListener('touchstart', (e) => {
    touchStartX = e.changedTouches[0].clientX;
    stopInspAuto();
  }, { passive: true });
  inspTrack.addEventListener('touchend', (e) => {
    const dx = e.changedTouches[0].clientX - touchStartX;
    if (Math.abs(dx) > 40) moveInsp(dx < 0 ? 1 : -1);
    startInspAuto();
  }, { passive: true });

  window.addEventListener('resize', applyInsp);
  startInspAuto();
}

// Live Search Bar & Autocomplete Suggestions (synced directly with Admin products)
const setupAutocomplete = (inputEl, suggestEl, onTyping) => {
  if (!inputEl || !suggestEl) return;
  let timer = null;
  let activeIdx = -1;

  const closeSuggest = () => {
    suggestEl.hidden = true;
    activeIdx = -1;
  };

  const renderSuggest = (data, query) => {
    suggestEl.innerHTML = '';
    const prods = data.products || [];
    const gals = data.gallery || [];
    if (!prods.length && !gals.length) {
      const empty = document.createElement('div');
      empty.className = 'suggest-empty';
      empty.textContent = `No matches for "${query}". Try tarpaulin, HDPE, PP, or poncho.`;
      suggestEl.appendChild(empty);
      suggestEl.hidden = false;
      return;
    }

    if (prods.length) {
      const hd = document.createElement('div');
      hd.className = 'suggest-head';
      hd.textContent = query ? 'Matching Products' : 'Popular Products';
      suggestEl.appendChild(hd);
      prods.forEach((p) => {
        const a = document.createElement('a');
        a.className = 'suggest-item';
        a.href = p.url;
        const img = document.createElement('img');
        img.src = p.thumb;
        img.alt = p.name;
        img.width = 44;
        img.height = 36;
        const meta = document.createElement('div');
        meta.className = 'suggest-meta';
        const b = document.createElement('b');
        b.textContent = p.name;
        const span = document.createElement('span');
        span.textContent = `${p.category} · ${p.gsm} · ${p.price}`;
        meta.appendChild(b);
        meta.appendChild(span);
        a.appendChild(img);
        a.appendChild(meta);
        suggestEl.appendChild(a);
      });
    }

    if (gals.length) {
      const hd = document.createElement('div');
      hd.className = 'suggest-head';
      hd.textContent = 'Applications';
      suggestEl.appendChild(hd);
      gals.forEach((g) => {
        const a = document.createElement('a');
        a.className = 'suggest-item';
        a.href = g.url;
        const img = document.createElement('img');
        img.src = g.thumb;
        img.alt = g.name;
        img.width = 44;
        img.height = 36;
        const meta = document.createElement('div');
        meta.className = 'suggest-meta';
        const b = document.createElement('b');
        b.textContent = g.name;
        const span = document.createElement('span');
        span.textContent = g.description;
        meta.appendChild(b);
        meta.appendChild(span);
        a.appendChild(img);
        a.appendChild(meta);
        suggestEl.appendChild(a);
      });
    }

    activeIdx = -1;
    suggestEl.hidden = false;
  };

  const fetchResults = async () => {
    const q = inputEl.value.trim();
    try {
      const r = await fetch('api/search.php?q=' + encodeURIComponent(q), {
        headers: { 'X-Requested-With': 'fetch' }
      });
      if (!r.ok) return;
      const data = await r.json();
      if (document.activeElement === inputEl && q === inputEl.value.trim()) renderSuggest(data, q);
    } catch {}
  };

  inputEl.addEventListener('focus', fetchResults);
  inputEl.addEventListener('input', () => {
    if (onTyping) onTyping();
    clearTimeout(timer);
    timer = setTimeout(fetchResults, 120);
  });

  inputEl.addEventListener('keydown', (e) => {
    const items = Array.from(suggestEl.querySelectorAll('.suggest-item'));
    if (suggestEl.hidden || !items.length) return;
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      activeIdx = (activeIdx + 1) % items.length;
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIdx = (activeIdx - 1 + items.length) % items.length;
    } else if (e.key === 'Enter' && activeIdx >= 0) {
      e.preventDefault();
      items[activeIdx].click();
      return;
    } else if (e.key === 'Escape') {
      closeSuggest();
      return;
    } else {
      return;
    }
    items.forEach((el, idx) => el.classList.toggle('active', idx === activeIdx));
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.search-box')) closeSuggest();
  });
};

setupAutocomplete($('#globalSearch'), $('#globalSuggest'));

if ($('#searchToggleBtn')) {
  $('#searchToggleBtn').onclick = () => {
    const form = $('#headerSearchForm');
    if (!form) return;
    $('#mainNav')?.classList.remove('open');
    $('#menu')?.setAttribute('aria-expanded', 'false');
    const isOpen = form.classList.toggle('open');
    $('#searchToggleBtn').setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (isOpen) $('#globalSearch')?.focus();
  };
}

// Products Catalogue Filter, Category Pills, Sort & Live Suggest
const catalogue = $('#catalogue');
if (catalogue) {
  const cards = Array.from(catalogue.children);
  let activeCat = $('#catPills .pill.active')?.dataset.cat || 'All';

  const applyCatalogFilter = () => {
    const query = ($('#filter')?.value || '').trim().toLowerCase();
    const words = query ? query.split(/\s+/) : [];
    const sortVal = $('#sortSelect')?.value || 'default';

    const sorted = [...cards].sort((a, b) => {
      if (sortVal === 'az') return a.dataset.title.localeCompare(b.dataset.title);
      if (sortVal === 'za') return b.dataset.title.localeCompare(a.dataset.title);
      return cards.indexOf(a) - cards.indexOf(b);
    });

    let visibleCount = 0;
    sorted.forEach((card) => {
      catalogue.appendChild(card);
      const matchCat = activeCat === 'All' || card.dataset.cat === activeCat;
      const matchText = !words.length || words.every((w) => card.dataset.name.includes(w));
      const show = matchCat && matchText;
      card.hidden = !show;
      if (show) visibleCount++;
    });

    $('#emptyCatalogue').hidden = visibleCount !== 0;
    if ($('#prodCount')) {
      $('#prodCount').textContent = `${visibleCount} of ${cards.length} products`;
    }
  };

  $$('#catPills .pill').forEach((pill) => {
    pill.onclick = () => {
      $$('#catPills .pill').forEach((p) => p.classList.remove('active'));
      pill.classList.add('active');
      activeCat = pill.dataset.cat;
      applyCatalogFilter();
    };
  });

  setupAutocomplete($('#filter'), $('#shopSuggest'), applyCatalogFilter);
  $('#sortSelect')?.addEventListener('change', applyCatalogFilter);
  applyCatalogFilter();
}

// Gallery Category Pills Filter
const galGrid = $('#galGrid');
if (galGrid) {
  const gCards = Array.from(galGrid.children);
  $$('#galPills .pill').forEach((pill) => {
    pill.onclick = () => {
      $$('#galPills .pill').forEach((p) => p.classList.remove('active'));
      pill.classList.add('active');
      const cat = pill.dataset.gcat;
      let count = 0;
      gCards.forEach((c) => {
        const show = cat === 'All' || c.dataset.gcat === cat;
        c.hidden = !show;
        if (show) count++;
      });
      if ($('#galCount')) {
        $('#galCount').textContent = `Showing ${count} of ${gCards.length} applications · Click any image to zoom`;
      }
    };
  });
}

// A typed product must not retain the previous card's ID.
$('#mProduct')?.addEventListener('input', () => {
  $('#enquiry input[name=product_id]').value = '';
});

// Footer Quick Quote Form
$('#footQuoteForm')?.addEventListener('submit', (e) => {
  e.preventDefault();
  const email = $('#footEmail')?.value.trim() || '';
  const form = $('#enquiry form');
  form.reset();
  form.querySelector('.result').textContent = '';
  $('#enquiry input[name=email]').value = email;
  $('#enquiry input[name=product]').value = '';
  const pidInput = $('#enquiry input[name=product_id]');
  if (pidInput) pidInput.value = '';
  openDialog($('#enquiry'));
  $('#footQuoteForm').reset();
});

// Single Product Page: Gallery, Options, Quantity & Tabs
const pdMain = $('#pdMainImg');
if (pdMain) {
  $$('#pdThumbs .pd-thumb').forEach((btn) => {
    btn.onclick = () => {
      $$('#pdThumbs .pd-thumb').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      pdMain.style.opacity = '0.35';
      setTimeout(() => {
        pdMain.src = btn.dataset.src;
        pdMain.style.opacity = '1';
      }, 140);
    };
  });

  $('#pdStage')?.addEventListener('click', () => {
    openLightbox(pdMain.src, pdMain.alt);
  });

  const bindActiveGroup = (selector, onSelect) => {
    $$(selector).forEach((el) => {
      el.onclick = () => {
        $$(selector).forEach((x) => x.classList.remove('active'));
        el.classList.add('active');
        if (onSelect) onSelect(el);
      };
    });
  };
  bindActiveGroup('#gsmOpts .gsm-btn');
  bindActiveGroup('#colorOpts .swatch', (el) => {
    const label = $('#selectedColorName');
    if (label && el.dataset.val) label.textContent = el.dataset.val;
  });

  const qtyInput = $('#qtyVal');
  $('#qtyMinus')?.addEventListener('click', () => {
    qtyInput.value = Math.max(1, (+qtyInput.value || 1) - 1);
  });
  $('#qtyPlus')?.addEventListener('click', () => {
    qtyInput.value = Math.max(1, (+qtyInput.value || 1) + 1);
  });

  $('#pdQuoteBtn')?.addEventListener('click', () => {
    const gsm = $('#gsmOpts .gsm-btn.active')?.dataset.val || '';
    const color = $('#colorOpts .swatch.active')?.dataset.val || '';
    const qty = qtyInput?.value || '1';
    $('#enquiry input[name=product]').dispatchEvent(new Event('input', { bubbles: true }));
    $('#enquiry input[name=product]').value = $('#pdQuoteBtn').dataset.product || '';
    const pidInput = $('#enquiry input[name=product_id]');
    if (pidInput) pidInput.value = $('#pdQuoteBtn').dataset.productId || '';
    if ($('#enquiry input[name=quantity]')) $('#enquiry input[name=quantity]').value = qty;
    if ($('#enquiry input[name=gsm]')) $('#enquiry input[name=gsm]').value = gsm;
    if ($('#enquiry input[name=size]')) $('#enquiry input[name=size]').value = '';
    const msgEl = $('#enquiry textarea[name=message]');
    if (msgEl && !msgEl.value.trim() && color) {
      msgEl.value = `Preferred color: ${color}. `;
    }
    openDialog($('#enquiry'));
  });

  $$('.tab-btn').forEach((tab) => {
    tab.onclick = () => {
      $$('.tab-btn').forEach((t) => t.classList.remove('active'));
      tab.classList.add('active');
      const target = tab.dataset.tab;
      ['desc', 'spec', 'rev'].forEach((id) => {
        const panel = document.getElementById('tab-' + id);
        if (panel) panel.hidden = id !== target;
      });
    };
  });
}

// Progressive Lazy-Loading Fade-In & Shimmer Cleanup
document.documentElement.classList.add('js-lazy');
$$('img[loading="lazy"]').forEach((img) => {
  const markLoaded = () => {
    img.classList.add('loaded');
    img.closest('.p-thumb, .range-img, .mosaic-item, .inspire-slide')?.classList.add('img-ready');
  };
  if (img.complete && img.naturalWidth > 0) {
    markLoaded();
  } else {
    img.addEventListener('load', markLoaded, { once: true });
    img.addEventListener('error', markLoaded, { once: true });
  }
});
setTimeout(() => {
  $$('img[loading="lazy"]:not(.loaded)').forEach((img) => {
    img.classList.add('loaded');
    img.closest('.p-thumb, .range-img, .mosaic-item, .inspire-slide')?.classList.add('img-ready');
  });
}, 2500);

// Staggered Scroll-Reveal Animations
if ('IntersectionObserver' in window) {
  const observer = new IntersectionObserver((entries) => {
    let delay = 0;
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.style.transitionDelay = `${Math.min(delay, 240)}ms`;
        entry.target.classList.add('reveal');
        observer.unobserve(entry.target);
        delay += 60;
      }
    });
  }, { threshold: 0.08 });

  $$('.anim').forEach((el) => observer.observe(el));
} else {
  $$('.anim').forEach((el) => el.classList.add('reveal'));
}

// Live AJAX Auto-Sync for approved reviews on Home & Product pages
const syncTargets = ['#reviewsSection', '#tab-rev'];
if (syncTargets.some((sel) => $(sel))) {
  setInterval(async () => {
    if (document.hidden || document.querySelector('dialog[open]')) return;
    try {
      const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'fetch' } });
      if (!res.ok) return;
      const html = await res.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      syncTargets.forEach((sel) => {
        const cur = $(sel);
        const nxt = doc.querySelector(sel);
        if (cur && nxt && cur.innerHTML !== nxt.innerHTML) {
          cur.innerHTML = nxt.innerHTML;
          cur.querySelectorAll('.anim').forEach((el) => el.classList.add('reveal'));
        }
      });
    } catch {}
  }, 12000);
}
