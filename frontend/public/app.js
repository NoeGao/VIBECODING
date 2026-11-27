'use strict';

const find = (selector) => document.querySelector(selector);
const report = find('#report');
const reportResult = find('#report-result');
const reportDni = report.elements.namedItem('dni');
const labels = { presente: 'Presentes', tardanza: 'Tardanzas', ausente: 'Ausencias' };
const days = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
let csrf = '';
let sessionVersion = 0;

async function api(action, data) {
    const url = new URL('api.php', window.location.href);
    url.searchParams.set('action', action);
    const options = data ? {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(data),
    } : {};
    const response = await fetch(url, options);
    const result = await response.json().catch(() => null);
    if (!response.ok || !result) throw new Error(result?.message ?? 'No se pudo comunicar con el servidor.');
    return result;
}

function message(element, content, error = false) {
    element.textContent = content;
    element.classList.toggle('error', error);
}

function element(tag, content) {
    const node = document.createElement(tag);
    node.textContent = content;
    return node;
}

function list(container, headers, rows, empty, title = '') {
    container.replaceChildren();
    if (rows.length === 0) {
        container.append(element('p', empty));
        return;
    }
    const wrapper = document.createElement('div');
    wrapper.className = 'table-scroll';
    const table = document.createElement('table');
    if (title) table.append(element('caption', title));
    const head = table.createTHead().insertRow();
    for (const label of headers) {
        const cell = element('th', label);
        cell.scope = 'col';
        head.append(cell);
    }
    const body = table.createTBody();
    for (const row of rows) {
        const entry = body.insertRow();
        for (const value of row) entry.insertCell().textContent = value;
    }
    wrapper.append(table);
    container.append(wrapper);
}

function clearReport() {
    reportResult.replaceChildren();
    reportResult.hidden = true;
}

async function loadCatalog() {
    const version = sessionVersion;
    const data = await api('catalog');
    if (version !== sessionVersion) return;
    data.activeClasses = data.classes.filter((item) => item.school_year > 0);
    for (const select of document.querySelectorAll('[data-catalog]')) {
        const selected = select.value;
        const key = select.dataset.catalog;
        const choices = data[key].map((item) => {
            const label = key === 'classes' || key === 'activeClasses'
                ? [item.course, item.subject, item.school_year || null].filter(Boolean).join(' · ')
                : [item.name, item.school_year || null].filter(Boolean).join(' · ');
            return new Option(label, item.id);
        });
        const placeholder = new Option(choices.length ? 'Seleccioná una opción' : 'Sin opciones disponibles', '');
        placeholder.disabled = true;
        select.replaceChildren(placeholder, ...choices);
        select.value = choices.some((option) => option.value === selected) ? selected : '';
    }
    list(find('#schedule-list'), ['Curso', 'Materia', 'Docente', 'Día', 'Desde', 'Hasta'],
        data.schedules.map((row) => [
            row.course + ' · ' + row.school_year, row.subject, row.teacher, days[row.weekday], row.starts_at, row.ends_at,
        ]), 'Todavía no hay horarios cargados.');
    list(find('#student-list'), ['DNI', 'Alumno', 'Curso', 'Ciclo'],
        data.students.map((row) => [row.dni, row.name, row.course ?? '—', row.school_year || '—']),
        'Todavía no hay alumnos.');
    list(find('#teacher-list'), ['Docente', 'Usuario'], data.teachers.map((row) => [row.name, row.username]),
        'Todavía no hay docentes.');
    list(find('#course-list'), ['Curso', 'Ciclo lectivo'], data.courses.map((row) => [row.name, row.school_year]),
        'Todavía no hay cursos.');
}

async function showSession(session) {
    sessionVersion++;
    csrf = session.csrf;
    const user = session.user;
    find('#account').hidden = !user;
    find('#workspace').hidden = !user;
    find('#signin').hidden = Boolean(user);
    for (const section of document.querySelectorAll('[data-admin]')) section.hidden = user?.role !== 'admin';
    find('#identity').textContent = user ? user.name + ' · ' + (user.role === 'admin' ? 'Administración' : 'Docente') : '';
    for (const form of document.querySelectorAll('form')) {
        form.reset();
        message(form.querySelector('[role="status"]'), '');
    }
    syncReportMode();
    clearReport();
    if (user) await loadCatalog();
}

function syncReportMode() {
    const individual = report.elements.namedItem('mode').value === 'student';
    find('#report-dni').hidden = !individual;
    reportDni.required = individual;
    reportDni.disabled = !individual;
}

function showReport(data) {
    const title = data.class.course + ' · ' + data.class.subject;
    const rangeLabel = data.student ? data.student.name + ' · ' + data.student.dni : 'Totales del período';
    const counts = document.createElement('dl');
    for (const [key, label] of Object.entries(labels)) {
        const item = document.createElement('div');
        item.append(element('dt', label), element('dd', data.counts[key]));
        counts.append(item);
    }
    const limit = data.class.absence_limit;
    const cycle = data.class.school_year ? 'Ciclo ' + data.class.school_year : 'Historial completo';
    const absences = data.cycleAbsences === 1 ? '1 falta' : data.cycleAbsences + ' faltas';
    const students = data.students === 1 ? '1 alumno' : data.students + ' alumnos';
    const summary = data.student
        ? cycle + ' · ' + absences + ' · Límite ' + limit + ' · ' + data.state
        : cycle + ' · ' + students + ' · ' + data.reached + ' en el límite · ' +
          data.exceeded + ' por encima · Límite ' + limit;
    reportResult.replaceChildren(element('h3', title), element('p', rangeLabel), counts, element('p', summary));
    if (data.student) {
        const history = document.createElement('div');
        const statuses = { presente: 'Presente', tardanza: 'Tardanza', ausente: 'Ausente' };
        list(history, ['Fecha', 'Estado'], data.records.map((row) => [
            row.class_date.split('-').reverse().join('/'), statuses[row.status],
        ]), 'Sin registros en el período seleccionado.', 'Historial de asistencia');
        reportResult.append(history);
    }
    reportResult.hidden = false;
}

report.addEventListener('input', () => {
    syncReportMode();
    clearReport();
    message(report.querySelector('[role="status"]'), '');
});

for (const form of document.querySelectorAll('form')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(form));
        const version = sessionVersion;
        const button = form.querySelector('button');
        const feedback = form.querySelector('[role="status"]');
        if (form.id === 'record') data.replace = form.elements.namedItem('replace').checked;
        button.disabled = true;
        message(feedback, '');
        try {
            const result = await api(form.id, data);
            if (version !== sessionVersion) return;
            if (form.id === 'login') {
                await showSession(result);
            } else if (form === report) {
                const current = Object.fromEntries(new FormData(form));
                if (JSON.stringify(data) === JSON.stringify(current)) showReport(result);
            } else {
                if (form.id === 'record') form.elements.namedItem('replace').checked = false;
                else form.reset();
                message(feedback, result.message);
                clearReport();
                if (form.id !== 'record') await loadCatalog();
            }
        } catch (error) {
            message(version === sessionVersion ? feedback : find('#connection'), error.message, true);
        } finally {
            button.disabled = false;
        }
    });
}

find('#logout').addEventListener('click', async () => {
    const button = find('#logout');
    button.disabled = true;
    try {
        await showSession(await api('logout', {}));
        message(find('#connection'), '');
    } catch (error) {
        message(find('#connection'), error.message, true);
    } finally {
        button.disabled = false;
    }
});

api('session').then(showSession).catch((error) => message(find('#connection'), error.message, true));
