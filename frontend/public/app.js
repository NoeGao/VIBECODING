'use strict';

const statusLabels = { presente: 'Presente', tardanza: 'Tardanza', ausente: 'Ausente' };
const reportResult = document.querySelector('#report-result');
const reportForm = document.querySelector('#report');

async function api(action, data) {
    const url = new URL('api.php', window.location.href);
    url.searchParams.set('action', action);
    let options;
    if (action === 'report') {
        for (const [key, value] of Object.entries(data)) url.searchParams.set(key, value);
    } else if (data) {
        options = {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data),
        };
    }
    const response = await fetch(url, options);
    const result = await response.json().catch(() => null);
    if (!response.ok || !result) throw new Error(result?.message ?? 'El servidor no pudo responder.');
    return result;
}

function showMessage(element, message, isError = false) {
    element.textContent = message;
    element.classList.toggle('error', isError);
}

async function loadSubjects() {
    const message = document.querySelector('#catalog-message');
    try {
        const { subjects } = await api('subjects');
        for (const select of document.querySelectorAll('select[name="subject"]')) {
            const selected = select.value;
            const placeholder = new Option('Seleccioná una materia', '');
            placeholder.disabled = true;
            select.replaceChildren(placeholder, ...subjects.map(({ id, name }) => new Option(name, id)));
            select.value = subjects.some(({ id }) => String(id) === selected) ? selected : '';
            select.form.querySelector('button').disabled = subjects.length === 0;
        }
        showMessage(message, subjects.length ? '' : 'Creá una materia para empezar.');
    } catch (error) {
        showMessage(message, error.message, true);
    }
}

function renderReport({ student, counts, records }) {
    document.querySelector('#report-name').textContent = `${student.name} · ${student.subject}`;
    const summary = document.querySelector('#counts');
    summary.replaceChildren();
    for (const [status, label] of Object.entries(statusLabels)) {
        const item = document.createElement('div');
        const term = document.createElement('dt');
        const value = document.createElement('dd');
        term.textContent = label;
        value.textContent = counts[status];
        item.append(term, value);
        summary.append(item);
    }
    const body = document.querySelector('#records');
    body.replaceChildren();
    for (const { class_date: date, status } of records) {
        const row = body.insertRow();
        row.insertCell().textContent = date.split('-').reverse().join('/');
        const cell = row.insertCell();
        cell.textContent = statusLabels[status];
        cell.classList.add(status);
    }
    body.closest('table').hidden = records.length === 0;
    document.querySelector('#no-records').hidden = records.length > 0;
    reportResult.hidden = false;
}

for (const form of document.querySelectorAll('form')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(form));
        const button = form.querySelector('button');
        const feedback = form.querySelector('[role="status"]');
        const subject = form.elements.namedItem('subject');
        if (form.id === 'record') data.replace = form.elements.namedItem('replace').checked;
        if (form.id === 'report') reportResult.hidden = true;
        button.disabled = true;
        showMessage(feedback, '');
        try {
            const result = await api(form.id, data);
            if (form.id === 'report') {
                if (data.dni === form.elements.namedItem('dni').value && data.subject === subject.value) {
                    renderReport(result);
                    showMessage(feedback, 'Informe disponible.');
                }
            } else {
                showMessage(feedback, result.message);
                if (form.id === 'add-subject') {
                    form.reset();
                    await loadSubjects();
                }
                if (form.id === 'record') {
                    form.elements.namedItem('replace').checked = false;
                    reportResult.hidden = true;
                    showMessage(reportForm.querySelector('[role="status"]'), '');
                }
            }
        } catch (error) {
            showMessage(feedback, error.message, true);
        } finally {
            button.disabled = false;
        }
    });
}

reportForm.addEventListener('input', () => {
    reportResult.hidden = true;
    showMessage(reportForm.querySelector('[role="status"]'), '');
});

loadSubjects();
