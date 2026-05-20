/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — assets/js/app.js                            ║
 * ║  JavaScript principal — Fetch API & interactions            ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * Partie 4.1 :
 *   ✅ loadEvents()      → fetch vers api/events.php
 *   ✅ submitReg()       → POST vers events/register.php
 *   ✅ debounceSearch()  → recherche live avec délai 400 ms
 *   ✅ submitCreate()    → POST vers events/create.php
 */

'use strict';

let currentTab = 'all';
let selected = null;
let debTimer = null;
let dashTimer = null;
let EVENTS_CACHE = [];

// ─────────────────────────────────────────────────────────────
// COULEURS CATÉGORIES
// ─────────────────────────────────────────────────────────────
const CAT_STYLE = {
  tech:     { bg: '#dbeafe', tx: '#1d4ed8', color: '#2563eb' },
  design:   { bg: '#ede9fe', tx: '#6d28d9', color: '#7c3aed' },
  business: { bg: '#fef3c7', tx: '#b45309', color: '#ea580c' },
  science:  { bg: '#dcfce7', tx: '#15803d', color: '#16a34a' },
};

function getCategoryColor(category) {
  return CAT_STYLE[category]?.color || '#0f1f3d';
}

// ─────────────────────────────────────────────────────────────
// NAVIGATION
// ─────────────────────────────────────────────────────────────
function showSection(id, btn) {
  ['events', 'dashboard', 'create'].forEach(section => {
    const el = document.getElementById('sec-' + section);
    if (el) {
      el.classList.toggle('hidden', section !== id);
    }
  });

  document.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));

  if (btn) {
    btn.classList.add('active');
  }

  if (id === 'events') {
    loadEvents();
  }

  if (id === 'dashboard') {
    startDash();
  }
}

// ─────────────────────────────────────────────────────────────
// 4.1 — CHARGEMENT DES ÉVÉNEMENTS VIA AJAX
// ─────────────────────────────────────────────────────────────
async function loadEvents() {
  const keyword = document.getElementById('search-input')?.value.trim() || '';
  const category = document.getElementById('filter-cat')?.value || '';
  const placesValue = document.getElementById('filter-places')?.value || '';

  showSkeletons();

  try {
    const response = await fetch('api/events.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        keyword: keyword,
        category: category,
        has_places: placesValue === '1',
        page: 1
      })
    });

    if (!response.ok) {
      throw new Error('HTTP ' + response.status);
    }

    const result = await response.json();

    if (!result.success) {
      toast(result.error || 'Erreur lors du chargement des événements.', 'error');
      renderCards([]);
      return;
    }

    let list = (result.data || []).map(e => ({
      id: parseInt(e.id),
      title: e.title,
      cat: e.category,
      date: e.event_date,
      loc: e.location,
      cap: parseInt(e.capacity) || 0,
      reg: parseInt(e.registered_count) || 0,
      available: parseInt(e.available_places) || 0,
      fill: parseInt(e.fill_percentage) || 0,
      desc: e.description || '',
      color: getCategoryColor(e.category)
    }));

    if (currentTab === 'upcoming') {
      list = list.filter(e => e.reg < e.cap);
    }

    if (currentTab === 'full') {
      list = list.filter(e => e.reg >= e.cap);
    }

    EVENTS_CACHE = list;

    renderCards(list);
    updateHeroFromList(list);

  } catch (error) {
    console.error('[EventHub] loadEvents error:', error);
    toast('Erreur de connexion au serveur.', 'error');

    const grid = document.getElementById('events-grid');
    if (grid) {
      grid.innerHTML = `
        <div class="col-span-3 text-center py-16">
          <div class="text-5xl mb-4">⚠️</div>
          <p class="font-display font-bold text-red-600">Impossible de charger les événements</p>
          <p class="text-slate-400 text-sm mt-2">Vérifiez api/events.php</p>
        </div>`;
    }
  }
}

function filterTab(tab, el) {
  currentTab = tab;

  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));

  if (el) {
    el.classList.add('active');
  }

  loadEvents();
}

// ─────────────────────────────────────────────────────────────
// RENDU DES CARTES
// ─────────────────────────────────────────────────────────────
function renderCards(list) {
  const grid = document.getElementById('events-grid');

  if (!grid) return;

  if (!list.length) {
    grid.innerHTML = `
      <div class="col-span-3 text-center py-16">
        <div class="text-5xl mb-4">🔍</div>
        <p class="font-display font-bold text-slate-600">Aucun événement trouvé</p>
        <p class="text-slate-400 text-sm mt-2">Modifiez vos filtres</p>
      </div>`;
    return;
  }

  grid.innerHTML = list.map(e => {
    const pct = e.fill || (e.cap > 0 ? Math.round((e.reg / e.cap) * 100) : 0);
    const full = e.reg >= e.cap;
    const warn = pct >= 80 && !full;
    const bar = full ? '#dc2626' : warn ? '#f59e0b' : e.color;
    const cs = CAT_STYLE[e.cat] || { bg: '#f1f5f9', tx: '#334155', color: '#0f1f3d' };
    const remaining = Math.max(e.cap - e.reg, 0);

    const d = new Date(e.date).toLocaleDateString('fr-FR', {
      weekday: 'short',
      day: 'numeric',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit'
    });

    return `
    <div class="event-card bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm" data-id="${e.id}">
      <div class="h-2" style="background:${e.color}"></div>

      <div class="p-5 flex flex-col flex-1">
        <div class="flex items-start gap-2 mb-3 flex-wrap">
          <span class="badge" style="background:${cs.bg};color:${cs.tx}">${escapeHtml(e.cat)}</span>
          ${full ? '<span class="badge" style="background:#fee2e2;color:#dc2626">Complet</span>' : ''}
          ${warn ? '<span class="badge" style="background:#fef3c7;color:#b45309">🔥 Quasi plein</span>' : ''}
        </div>

        <h3 class="font-display font-bold text-base text-slate-900 mb-1 leading-snug">${escapeHtml(e.title)}</h3>

        <p class="text-xs text-slate-500 mb-1 flex items-center gap-1">📅 ${d}</p>
        <p class="text-xs text-slate-500 mb-3 flex items-center gap-1">📍 ${escapeHtml(e.loc)}</p>

        <p class="text-xs text-slate-600 leading-relaxed flex-1">${escapeHtml(e.desc)}</p>

        <div class="mt-4">
          <div class="flex justify-between text-xs font-display font-bold mb-1">
            <span class="text-slate-500">Capacité</span>
            <span style="color:${bar}" id="pl-${e.id}">${e.reg} / ${e.cap}</span>
          </div>

          <div class="cap-bar">
            <div class="cap-bar-fill" id="bar-${e.id}" style="width:${pct}%;background:${bar}"></div>
          </div>

          ${!full ? `<p class="text-xs text-slate-400 mt-1" id="remaining-${e.id}">${remaining} place${remaining > 1 ? 's' : ''} restante${remaining > 1 ? 's' : ''}</p>` : ''}
        </div>

        <button
          ${full ? 'disabled' : `onclick="openReg(${e.id})"`}
          id="btn-${e.id}"
          class="mt-4 w-full py-2.5 rounded-xl font-display font-bold text-xs text-white tracking-wide transition
          ${full ? 'opacity-40 cursor-not-allowed' : 'hover:opacity-90'}"
          style="background:${full ? '#94a3b8' : e.color}">
          ${full ? 'Complet' : "S'inscrire →"}
        </button>
      </div>
    </div>`;
  }).join('');
}

// ─────────────────────────────────────────────────────────────
// MODALE INSCRIPTION
// ─────────────────────────────────────────────────────────────
function openReg(id) {
  selected = EVENTS_CACHE.find(e => e.id === id);

  if (!selected) {
    toast('Événement introuvable.', 'error');
    return;
  }

  const pct = selected.cap > 0 ? Math.round((selected.reg / selected.cap) * 100) : 0;
  const rem = Math.max(selected.cap - selected.reg, 0);

  document.getElementById('m-title').textContent = selected.title;

  document.getElementById('m-info').textContent =
    new Date(selected.date).toLocaleDateString('fr-FR', {
      day: 'numeric',
      month: 'long',
      year: 'numeric'
    }) + ' · ' + selected.loc;

  document.getElementById('m-places').textContent =
    `${rem} place${rem > 1 ? 's' : ''} restante${rem > 1 ? 's' : ''}`;

  document.getElementById('m-bar').style.width = pct + '%';
  document.getElementById('m-bar').style.background = pct >= 80 ? '#f59e0b' : '#2563eb';

  document.getElementById('modal-reg').classList.remove('hidden');
}

function closeReg() {
  document.getElementById('modal-reg').classList.add('hidden');
  selected = null;
}

// ─────────────────────────────────────────────────────────────
// 4.1 — INSCRIPTION EN TEMPS RÉEL
// ─────────────────────────────────────────────────────────────
async function submitReg() {
  const name = document.getElementById('r-name').value.trim();
  const email = document.getElementById('r-email').value.trim();

  if (!name || !email) {
    toast('Remplissez tous les champs.', 'error');
    return;
  }

  if (!isValidEmail(email)) {
    toast('Email invalide.', 'error');
    return;
  }

  if (!selected) {
    toast('Aucun événement sélectionné.', 'error');
    return;
  }

  setLoad('btn-reg', 'lbl-reg', 'spn-reg', true, 'Inscription…');

  try {
    const response = await fetch('events/register.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        event_id: selected.id,
        name: name,
        email: email
      })
    });

    const result = await response.json();

    if (!result.success) {
      toast(result.error || 'Erreur lors de l’inscription.', 'error');
      return;
    }

    selected.reg += 1;
    selected.fill = parseInt(result.capacity_pct) || Math.round((selected.reg / selected.cap) * 100);

    updateCardAfterRegistration(selected, result);

    closeReg();

    document.getElementById('r-name').value = '';
    document.getElementById('r-email').value = '';

    if (result.email_sent) {
      toast('Inscription réussie ! Email de confirmation envoyé.', 'success');
    } else {
      toast('Inscription réussie, mais l’email n’a pas pu être envoyé.', 'info');
    }

    if (result.alert_sent) {
      toast('⚠️ Alerte 80% envoyée à l’organisateur.', 'info');
    }

    updateHeroFromList(EVENTS_CACHE);

  } catch (error) {
    console.error('[EventHub] submitReg error:', error);
    toast('Erreur serveur ou problème de connexion.', 'error');
  } finally {
    setLoad('btn-reg', 'lbl-reg', 'spn-reg', false, "S'inscrire & recevoir le ticket PDF");
  }
}

function updateCardAfterRegistration(event, result) {
  const pct = parseInt(result.capacity_pct) || event.fill;
  const remaining = Math.max(event.cap - event.reg, 0);

  const plEl = document.getElementById(`pl-${event.id}`);
  const barEl = document.getElementById(`bar-${event.id}`);
  const btnEl = document.getElementById(`btn-${event.id}`);
  const remainingEl = document.getElementById(`remaining-${event.id}`);

  if (plEl) {
    plEl.textContent = `${event.reg} / ${event.cap}`;
  }

  if (barEl) {
    barEl.style.width = pct + '%';
    barEl.style.background = pct >= 100 ? '#dc2626' : pct >= 80 ? '#f59e0b' : event.color;
  }

  if (remainingEl) {
    remainingEl.textContent = `${remaining} place${remaining > 1 ? 's' : ''} restante${remaining > 1 ? 's' : ''}`;
  }

  if (result.is_full && btnEl) {
    btnEl.disabled = true;
    btnEl.textContent = 'Complet';
    btnEl.style.background = '#94a3b8';
    btnEl.classList.add('opacity-40', 'cursor-not-allowed');

    if (remainingEl) {
      remainingEl.remove();
    }
  }
}

// ─────────────────────────────────────────────────────────────
// CRÉATION D'ÉVÉNEMENT — POST vers events/create.php
// ─────────────────────────────────────────────────────────────
async function submitCreate() {
  const title = document.getElementById('f-title').value.trim();
  const description = document.getElementById('f-desc').value.trim();
  const date = document.getElementById('f-date').value.trim();
  const location = document.getElementById('f-lieu').value.trim();
  const capacity = document.getElementById('f-cap').value.trim();
  const category = document.getElementById('f-cat').value.trim();
  const organizerEmail = document.getElementById('f-email').value.trim();

  if (!title || !description || !date || !location || !capacity || !category || !organizerEmail) {
    toast('Veuillez remplir tous les champs obligatoires.', 'error');
    return;
  }

  if (parseInt(capacity) <= 0) {
    toast('La capacité doit être supérieure à 0.', 'error');
    return;
  }

  if (!isValidEmail(organizerEmail)) {
    toast('Email organisateur invalide.', 'error');
    return;
  }

  setLoad('btn-create', 'lbl-create', 'spn-create', true, 'Création…');

  try {
    const response = await fetch('events/create.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        title: title,
        description: description,
        date: date,
        location: location,
        capacity: capacity,
        category: category,
        organizer_email: organizerEmail
      })
    });

    const result = await response.json();

    if (!result.success) {
      toast(result.error || 'Erreur lors de la création.', 'error');
      return;
    }

    toast('Événement créé avec succès !', 'success');

    document.getElementById('f-title').value = '';
    document.getElementById('f-desc').value = '';
    document.getElementById('f-date').value = '';
    document.getElementById('f-lieu').value = '';
    document.getElementById('f-cap').value = '';
    document.getElementById('f-cat').value = '';
    document.getElementById('f-email').value = '';

    showSection('events', document.querySelectorAll('.nav-link')[0]);
    await loadEvents();

  } catch (error) {
    console.error('[EventHub] submitCreate error:', error);
    toast('Erreur serveur ou problème de connexion.', 'error');
  } finally {
    setLoad('btn-create', 'lbl-create', 'spn-create', false, "Créer l'événement");
  }
}

// ─────────────────────────────────────────────────────────────
// DASHBOARD — VERSION TEMPORAIRE
// La vraie version vient dans Partie 4.2
// ─────────────────────────────────────────────────────────────
function startDash() {
  fetchStats();

  if (dashTimer) {
    clearInterval(dashTimer);
  }

  dashTimer = setInterval(fetchStats, 30000);
}

async function fetchStats() {
  const total = EVENTS_CACHE.reduce((s, e) => s + e.reg, 0);
  const taux = EVENTS_CACHE.length
    ? Math.round(EVENTS_CACHE.reduce((s, e) => s + (e.cap > 0 ? (e.reg / e.cap) * 100 : 0), 0) / EVENTS_CACHE.length)
    : 0;
  const alerts = EVENTS_CACHE.filter(e => e.cap > 0 && e.reg / e.cap >= 0.8).length;

  anim('d-total', total);
  anim('d-new', 0);

  const tauxEl = document.getElementById('d-taux');
  const alertEl = document.getElementById('d-alert');

  if (tauxEl) tauxEl.textContent = taux + '%';
  if (alertEl) alertEl.textContent = alerts;

  const top = [...EVENTS_CACHE]
    .sort((a, b) => (b.cap > 0 ? b.reg / b.cap : 0) - (a.cap > 0 ? a.reg / a.cap : 0))
    .slice(0, 3);

  const topList = document.getElementById('top-list');

  if (topList) {
    topList.innerHTML = top.map((e, i) => {
      const pct = e.cap > 0 ? Math.round((e.reg / e.cap) * 100) : 0;
      const bar = pct >= 80 ? '#f59e0b' : '#2563eb';

      return `
      <div class="flex items-center gap-4 p-3 rounded-xl bg-slate-50">
        <span class="font-display font-black text-2xl text-slate-200">0${i + 1}</span>

        <div class="flex-1">
          <p class="font-display font-bold text-sm text-slate-900 mb-1">${escapeHtml(e.title)}</p>
          <div class="cap-bar">
            <div class="cap-bar-fill" style="width:${pct}%;background:${bar}"></div>
          </div>
        </div>

        <span class="badge font-display" style="background:${pct >= 100 ? '#fee2e2' : pct >= 80 ? '#fef3c7' : '#dbeafe'};color:${pct >= 100 ? '#dc2626' : pct >= 80 ? '#b45309' : '#1d4ed8'}">${pct}%</span>
      </div>`;
    }).join('');
  }

  const lastUpdate = document.getElementById('last-update');
  if (lastUpdate) {
    lastUpdate.textContent = 'Mis à jour à ' + new Date().toLocaleTimeString('fr-FR');
  }
}

// ─────────────────────────────────────────────────────────────
// DEBOUNCE 400ms
// ─────────────────────────────────────────────────────────────
function debounceSearch() {
  clearTimeout(debTimer);
  debTimer = setTimeout(loadEvents, 400);
}

// ─────────────────────────────────────────────────────────────
// UTILITAIRES
// ─────────────────────────────────────────────────────────────
function showSkeletons() {
  const grid = document.getElementById('events-grid');

  if (!grid) return;

  grid.innerHTML = Array(3).fill(`
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="skeleton h-2 w-full mb-4 -mx-5 -mt-5" style="width:calc(100% + 40px);border-radius:0"></div>
      <div class="skeleton h-5 w-3/4 mb-2 mt-2"></div>
      <div class="skeleton h-3 w-1/2 mb-1"></div>
      <div class="skeleton h-3 w-2/3 mb-4"></div>
      <div class="skeleton h-2 w-full mb-4"></div>
      <div class="skeleton h-9 w-28 rounded-xl"></div>
    </div>
  `).join('');
}

function toast(msg, type = 'info') {
  const c = document.getElementById('toast-container');

  if (!c) {
    alert(msg);
    return;
  }

  const t = document.createElement('div');

  t.className = `toast ${type}`;
  t.textContent = msg;

  c.appendChild(t);

  setTimeout(() => {
    t.style.cssText = 'opacity:0;transform:translateX(120%);transition:all .3s';
    setTimeout(() => t.remove(), 300);
  }, 3500);
}

function setLoad(btn, lbl, spn, on, txt) {
  const btnEl = document.getElementById(btn);
  const lblEl = document.getElementById(lbl);
  const spnEl = document.getElementById(spn);

  if (!btnEl || !lblEl || !spnEl) return;

  btnEl.disabled = on;
  spnEl.classList.toggle('hidden', !on);

  if (txt) {
    lblEl.textContent = txt;
  }
}

function anim(id, target) {
  const el = document.getElementById(id);

  if (!el) return;

  const start = parseInt(el.textContent) || 0;
  const diff = target - start;
  const steps = 20;

  let i = 0;

  const iv = setInterval(() => {
    i++;
    el.textContent = Math.round(start + diff * (i / steps));

    if (i >= steps) {
      el.textContent = target;
      clearInterval(iv);
    }
  }, 20);
}

function updateHeroFromList(list) {
  anim('h-total', list.length);
  anim('h-inscrits', list.reduce((sum, e) => sum + e.reg, 0));
  anim('h-complets', list.filter(e => e.reg >= e.cap).length);
  anim('h-new24', 0);
}

function openLogin() {
  document.getElementById('modal-login').classList.remove('hidden');
}

function fakeLogin() {
  document.getElementById('modal-login').classList.add('hidden');
  toast('Connecté en tant qu’organisateur', 'success');
}

function isValidEmail(email) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

function escapeHtml(value) {
  return String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

// ─────────────────────────────────────────────────────────────
// FERMETURE MODALS AU CLIC SUR OVERLAY
// ─────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const modalReg = document.getElementById('modal-reg');
  const modalLogin = document.getElementById('modal-login');

  if (modalReg) {
    modalReg.addEventListener('click', e => {
      if (e.target === e.currentTarget) closeReg();
    });
  }

  if (modalLogin) {
    modalLogin.addEventListener('click', e => {
      if (e.target === e.currentTarget) e.currentTarget.classList.add('hidden');
    });
  }

  loadEvents();
});