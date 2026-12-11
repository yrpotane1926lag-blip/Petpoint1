(() => {
    let controller;

    function renderAdminCharts() {
        const chartData = document.querySelector('#admin-chart-data');
        if (!chartData || typeof Chart === 'undefined') return;

        const data = JSON.parse(chartData.textContent);
        const { statusLabels, statusValues, typeLabels, typeValues, monthlyLabels, monthlyValues } = data;
        const chart = (id, configuration) => {
            const canvas = document.getElementById(id);
            if (canvas) new Chart(canvas, configuration);
        };
        const palette = { Available: '#218051', Pending: '#c47113', Reserved: '#2563a6', Adopted: '#654599' };
        const countAxis = { beginAtZero: true, suggestedMax: 1, ticks: { precision: 0 } };

        chart('availabilityChart', {
            type: 'doughnut',
            data: { labels: statusLabels, datasets: [{ data: statusValues, backgroundColor: statusLabels.map((label) => palette[label] ?? '#626b78'), borderWidth: 0 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });

        chart('petTypeChart', {
            type: 'bar',
            data: { labels: typeLabels, datasets: [{ label: 'Pets', data: typeValues, backgroundColor: '#f3961c', borderRadius: 6 }] },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: countAxis }, plugins: { legend: { display: false } } }
        });

        chart('applicationOutcomesChart', {
            type: 'bar',
            data: {
                labels: data.outcomeLabels,
                datasets: [{
                    label: 'Applications',
                    data: data.outcomeCounts,
                    backgroundColor: ['#a85e04', '#2563a6', '#218051', '#a83443', '#654599', '#626b78'],
                    borderRadius: 5
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: { x: countAxis },
                plugins: { legend: { display: false } }
            }
        });

        chart('monthlyApplicationsChart', {
            type: 'line',
            data: { labels: monthlyLabels, datasets: [
                { label: 'Applications submitted', data: monthlyValues, borderColor: '#a85e04', backgroundColor: '#a85e04', pointRadius: 4 },
                { label: 'Adoptions completed', data: data.monthlyCompletions, borderColor: '#218051', backgroundColor: '#218051', pointRadius: 4, borderDash: [6, 4] }
            ] },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: countAxis }, plugins: { legend: { position: 'bottom' } } }
        });

        chart('demandChart', {
            type: 'bar',
            data: { labels: data.demandLabels, datasets: [
                { label: 'Applications', data: data.demandApplications, backgroundColor: '#a85e04', borderRadius: 4 },
                { label: 'Completed', data: data.demandCompletions, backgroundColor: '#218051', borderRadius: 4 }
            ] },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, scales: { x: countAxis }, plugins: { legend: { position: 'bottom' } } }
        });
    }

    function initializeAdmin() {
        const view = document.querySelector('[data-admin-view]');
        if (!view) return;
        document.title = `PetPoint | ${view.dataset.adminTitle}`;
        for (const link of document.querySelectorAll('[data-admin-nav]')) {
            if (link.dataset.adminNav === view.dataset.adminView) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        }
        renderAdminCharts();
        controller = new AbortController();
        const { signal } = controller;
        const decisionForm = document.querySelector('#bulk-decisions');
        if (!decisionForm) return;
        const saveDecisions = decisionForm.querySelector('button');
        const pendingDecisions = document.querySelector('#pending-decisions');
        const decisionRows = Array.from(document.querySelectorAll('[data-decision-id]'), (row) => {
            const status = row.querySelector('select');
            const notes = row.querySelector('textarea');
            return { id: row.dataset.decisionId, status, notes, initialStatus: status.value, initialNotes: notes.value };
        });
        const hasEdits = ({ status, notes, initialStatus, initialNotes }) =>
            status.value !== initialStatus || notes.value !== initialNotes;
        function warnUnsavedDecisions(event) {
            event.preventDefault();
            event.returnValue = true;
        }
        function updateSaveDecisions() {
            const count = decisionRows.filter(hasEdits).length;
            if (count) {
                window.addEventListener('beforeunload', warnUnsavedDecisions, { signal });
            } else {
                window.removeEventListener('beforeunload', warnUnsavedDecisions);
            }
            saveDecisions.disabled = count === 0;
            pendingDecisions.textContent = count ? `${count} unsaved ${count === 1 ? 'decision' : 'decisions'}` : '';
        }
        for (const { status, notes } of decisionRows) {
            status.addEventListener('change', updateSaveDecisions);
            notes.addEventListener('input', updateSaveDecisions);
        }
        decisionForm.addEventListener('submit', (event) => {
            const changes = decisionRows.filter(hasEdits);
            if (!changes.length) {
                event.preventDefault();
                return;
            }
            if (changes.some(({ status, initialStatus }) => status.value === "Completed" && initialStatus !== "Completed")
                && !window.confirm("Completing an adoption closes its waitlist, rejects the remaining applicants, and sends them an email. Save decisions?")) {
                event.preventDefault();
                return;
            }
            decisionForm.elements.decisions.value = JSON.stringify(Object.fromEntries(changes.map(({ id, status, notes }) =>
                [id, { status: status.value, notes: notes.value }])));
            window.removeEventListener('beforeunload', warnUnsavedDecisions);
            saveDecisions.disabled = true;
        });
        window.addEventListener('pageshow', updateSaveDecisions, { signal });
        document.addEventListener("petpoint:before-update", (event) => {
            if (event.detail.form !== decisionForm && decisionRows.some(hasEdits)
                && !window.confirm("You have unsaved adoption decisions. Discard them?")) {
                event.preventDefault();
            }
        }, { signal });
        document.addEventListener("petpoint:update-failed", updateSaveDecisions, { signal });
        updateSaveDecisions();
        for (const button of document.querySelectorAll('[data-screening]')) {
            button.addEventListener('click', () => document.getElementById(button.dataset.screening).showModal());
        }
    }

    document.addEventListener("petpoint:before-replace", () => {
        controller?.abort();
        if (typeof Chart !== "undefined") {
            document.querySelectorAll("main canvas").forEach((canvas) => Chart.getChart(canvas)?.destroy());
        }
    });
    document.addEventListener("petpoint:updated", initializeAdmin);
    const oldUrl = new URL(location.href);
    const oldSection = oldUrl.hash.slice(1);
    if (!['view', 'edit_pet', 'pet_form'].some((key) => oldUrl.searchParams.has(key))
        && ['analysis', 'pets', 'requests', 'users', 'pet-form'].includes(oldSection)) {
        oldUrl.searchParams.set('view', oldSection);
        location.replace(oldUrl);
    } else {
        initializeAdmin();
    }
})();
