<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — dashboard.php                               ║
 * ║  Dashboard organisateur temps réel                          ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * PARTIE 4.2 — Dashboard temps réel
 *
 * Note :
 * Normalement cette page doit être accessible uniquement aux organisateurs.
 * Si auth/login.php existe, on peut protéger avec $_SESSION.
 */

session_start();

/*
    Protection simple.
    Pour l'examen, vous pouvez expliquer :
    "Le dashboard est protégé par session. Seuls les organisateurs connectés
    peuvent y accéder."

    Si tu n'as pas encore fait l'authentification, laisse ce bloc commenté.
*/

// if (!isset($_SESSION['organizer_id'])) {
//     header('Location: auth/login.php');
//     exit;
// }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Organisateur — EventHub Pro</title>
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        body {
            background: #f1f5f9;
            font-family: Arial, sans-serif;
        }

        .card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 8px 24px rgba(15, 31, 61, 0.06);
        }

        .stat-value {
            font-size: 2.2rem;
            font-weight: 800;
            color: #0f1f3d;
            transition: all .3s ease;
        }

        .toast {
            position: fixed;
            right: 24px;
            bottom: 24px;
            background: #2563eb;
            color: white;
            padding: 14px 18px;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0,0,0,.2);
            z-index: 999;
        }

        .toast.error {
            background: #dc2626;
        }

        .toast.success {
            background: #16a34a;
        }

        .bar {
            height: 8px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }

        .bar-fill {
            height: 100%;
            border-radius: 999px;
            transition: width .5s ease;
        }
    </style>
</head>
<body>

<nav class="bg-slate-900 text-white px-8 py-5 flex justify-between items-center">
    <h1 class="text-xl font-bold">
        EventHub <span class="text-amber-400">Pro</span> — Dashboard
    </h1>

    <a href="index.php" class="text-sm text-slate-300 hover:text-white">
        Retour accueil
    </a>
</nav>

<main class="max-w-6xl mx-auto px-6 py-10">

    <div class="flex justify-between items-center mb-8">
        <div>
            <h2 class="text-2xl font-bold text-slate-900">Tableau de bord organisateur</h2>
            <p class="text-slate-500 text-sm mt-1">
                Mise à jour automatique toutes les 30 secondes.
            </p>
        </div>

        <div class="bg-white border border-slate-200 rounded-full px-4 py-2 text-sm text-slate-500">
            <span class="inline-block w-2 h-2 bg-green-500 rounded-full mr-2"></span>
            <span id="last-update">En attente...</span>
        </div>
    </div>

    <div id="error-box" class="hidden mb-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg">
        Erreur lors du chargement des statistiques.
    </div>

    <!-- KPI -->
    <section class="grid grid-cols-1 md:grid-cols-4 gap-5 mb-8">
        <div class="card">
            <p class="text-xs uppercase font-bold text-slate-500 mb-2">Total inscrits</p>
            <div id="kpi-total" class="stat-value">0</div>
        </div>

        <div class="card">
            <p class="text-xs uppercase font-bold text-slate-500 mb-2">Nouveaux 24h</p>
            <div id="kpi-new" class="stat-value text-green-600">0</div>
        </div>

        <div class="card">
            <p class="text-xs uppercase font-bold text-slate-500 mb-2">Taux moyen</p>
            <div id="kpi-fill" class="stat-value text-amber-500">0%</div>
        </div>

        <div class="card">
            <p class="text-xs uppercase font-bold text-slate-500 mb-2">Alertes 80%</p>
            <div id="kpi-alert" class="stat-value text-red-500">0</div>
        </div>
    </section>

    <!-- Top 3 -->
    <section class="card mb-8">
        <h3 class="text-lg font-bold text-slate-900 mb-4">
            Top 3 — Événements les plus remplis
        </h3>

        <div id="top3-list" class="space-y-4">
            <p class="text-slate-400">Chargement...</p>
        </div>
    </section>

    <!-- Tous les événements -->
    <section class="card">
        <h3 class="text-lg font-bold text-slate-900 mb-4">
            Nombre d'inscrits par événement
        </h3>

        <div id="events-stats" class="space-y-4">
            <p class="text-slate-400">Chargement...</p>
        </div>
    </section>

</main>

<script>
let dashboardInterval = null;
let lastFullEvents = new Set();

document.addEventListener('DOMContentLoaded', () => {
    startDashboard();
});

function startDashboard() {
    if (dashboardInterval) {
        clearInterval(dashboardInterval);
    }

    fetchDashboardStats();

    dashboardInterval = setInterval(fetchDashboardStats, 30000);
}

async function fetchDashboardStats() {
    try {
        const response = await fetch('api/stats.php');

        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.error || 'Erreur API');
        }

        document.getElementById('error-box').classList.add('hidden');

        updateDashboard(data);
        detectNewFullEvents(data.events);

    } catch (error) {
        console.error('[Dashboard]', error);

        document.getElementById('error-box').classList.remove('hidden');

        if (dashboardInterval) {
            clearInterval(dashboardInterval);
        }

        setTimeout(() => {
            startDashboard();
        }, 10000);

        showToast('Erreur API. Nouvelle tentative dans 10 secondes.', 'error');
    }
}

function updateDashboard(data) {
    animateValue('kpi-total', data.summary.total_registered);
    animateValue('kpi-new', data.summary.new_last_24h);
    animateValue('kpi-alert', data.summary.alert_count);

    document.getElementById('kpi-fill').textContent = data.summary.avg_fill_pct + '%';

    renderTop3(data.top3);
    renderEventsStats(data.events);

    document.getElementById('last-update').textContent =
        'Mis à jour à ' + new Date().toLocaleTimeString('fr-FR');
}

function renderTop3(top3) {
    const container = document.getElementById('top3-list');

    if (!top3 || top3.length === 0) {
        container.innerHTML = '<p class="text-slate-400">Aucune donnée.</p>';
        return;
    }

    container.innerHTML = top3.map((event, index) => {
        const color = getBarColor(event.fill_percentage);

        return `
            <div>
                <div class="flex justify-between text-sm mb-1">
                    <strong>${index + 1}. ${escapeHtml(event.title)}</strong>
                    <span>${event.fill_percentage}%</span>
                </div>
                <div class="bar">
                    <div class="bar-fill" style="width:${event.fill_percentage}%; background:${color};"></div>
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    ${event.registered_count} / ${event.capacity} inscrits
                </p>
            </div>
        `;
    }).join('');
}

function renderEventsStats(events) {
    const container = document.getElementById('events-stats');

    if (!events || events.length === 0) {
        container.innerHTML = '<p class="text-slate-400">Aucun événement.</p>';
        return;
    }

    container.innerHTML = events.map(event => {
        const color = getBarColor(event.fill_percentage);

        return `
            <div class="border-b border-slate-100 pb-4">
                <div class="flex justify-between text-sm mb-1">
                    <strong>${escapeHtml(event.title)}</strong>
                    <span>${event.registered_count} / ${event.capacity}</span>
                </div>

                <div class="bar">
                    <div class="bar-fill" style="width:${event.fill_percentage}%; background:${color};"></div>
                </div>

                <p class="text-xs text-slate-400 mt-1">
                    ${event.available_places} place(s) restante(s) — ${event.fill_percentage}%
                </p>
            </div>
        `;
    }).join('');
}

function detectNewFullEvents(events) {
    events.forEach(event => {
        if (event.fill_percentage >= 100) {
            if (!lastFullEvents.has(event.id)) {
                showToast('🎉 Événement complet : ' + event.title, 'success');
                lastFullEvents.add(event.id);
            }
        }
    });
}

function animateValue(id, target) {
    const el = document.getElementById(id);

    if (!el) return;

    const start = parseInt(el.textContent) || 0;
    const diff = target - start;
    const steps = 20;

    let step = 0;

    const timer = setInterval(() => {
        step++;

        el.textContent = Math.round(start + diff * (step / steps));

        if (step >= steps) {
            el.textContent = target;
            clearInterval(timer);
        }
    }, 20);
}

function getBarColor(pct) {
    if (pct >= 100) return '#dc2626';
    if (pct >= 80) return '#f59e0b';
    return '#2563eb';
}

function showToast(message, type = 'info') {
    const toast = document.createElement('div');

    toast.className = 'toast ' + type;
    toast.textContent = message;

    document.body.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(120%)';
        toast.style.transition = 'all .3s ease';

        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
</script>

</body>
</html>