<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

include __DIR__ . '/../layouts/header.php';

$rol_id  = (int)($_SESSION['rol_id'] ?? 0);
$uid     = (int)($_SESSION['usuario_id'] ?? 0);
$isAdmin = ($rol_id === 1);

$usuariosFiltro = $usuariosFiltro ?? [];
$grupos = $grupos ?? null;

$anioActual = (int)date('Y');
$anios = $anios ?? [$anioActual - 1, $anioActual, $anioActual + 1];
?>

<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>

<style>
/* ================================================================
   CALENDARIO — Fuentes Bros brand palette
   ================================================================ */

.cal-wrap {
  padding: 0 0 32px;
  max-width: 1400px;
}

/* ── Tarjeta de filtros ──────────────────────────────────────── */
.cal-filter-card {
  background: #140a50;
  border: 1px solid rgba(48,148,153,.20);
  border-radius: 14px;
  padding: 16px 20px 20px;
  margin-bottom: 14px;
}
.cal-filter-title {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 1px;
  text-transform: uppercase;
  color: #309499;
  margin-bottom: 14px;
  display: flex;
  align-items: center;
  gap: 7px;
}
.cal-filters {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(155px, 1fr));
  gap: 10px;
  align-items: end;
}
.cal-filters .fg {
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.cal-filters label {
  font-size: 11px;
  font-weight: 700;
  color: #309499;
  text-transform: uppercase;
  letter-spacing: .8px;
}
.cal-filters select,
.cal-filters input[type="text"] {
  background: rgba(12,5,59,.85);
  border: 1px solid rgba(48,148,153,.28);
  border-radius: 8px;
  color: #fff;
  padding: 9px 12px;
  font-family: 'Jost', sans-serif;
  font-size: 13px;
  outline: none;
  transition: border-color .2s ease, box-shadow .2s ease;
}
.cal-filters select:focus,
.cal-filters input[type="text"]:focus {
  border-color: #309499;
  box-shadow: 0 0 0 3px rgba(48,148,153,.18);
}
.cal-filters select option { background: #0c053b; color: #fff; }
.fg-search { grid-column: span 2; }

/* ── Leyenda ─────────────────────────────────────────────────── */
.cal-legend {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  margin-bottom: 10px;
  padding: 10px 16px;
  background: rgba(20,10,80,.60);
  border: 1px solid rgba(255,255,255,.07);
  border-radius: 10px;
}
.cal-legend-item {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 12px;
  color: rgba(255,255,255,.75);
  font-weight: 500;
}
.cal-legend-dot {
  width: 11px; height: 11px;
  border-radius: 50%;
  flex-shrink: 0;
}
.cal-legend-dot.ok   { background: #90be6d; }
.cal-legend-dot.warn { background: #fca311; }
.cal-legend-dot.due  { background: #e63946; }
.cal-legend-dot.hol  { background: rgba(230,57,70,.70); border: 1px solid #e63946; }
.cal-legend-sep {
  width: 1px; height: 16px;
  background: rgba(255,255,255,.12);
  align-self: center;
}

/* ── Barra de navegación ─────────────────────────────────────── */
.cal-nav-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
.cal-nav-left, .cal-nav-right {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.cal-title {
  font-weight: 800;
  font-size: 17px;
  color: #fff;
  padding: 0 8px;
  min-width: 100px;
}

/* Botones calendario */
.cal-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border-radius: 8px;
  padding: 8px 14px;
  font-family: 'Jost', sans-serif;
  font-weight: 600;
  font-size: 13px;
  cursor: pointer;
  border: 1px solid rgba(255,255,255,.14);
  background: rgba(255,255,255,.06);
  color: #fff;
  transition: background .15s ease, border-color .15s ease, transform .1s ease;
  white-space: nowrap;
}
.cal-btn:hover {
  background: rgba(255,255,255,.12);
  border-color: rgba(255,255,255,.22);
}
.cal-btn:active { transform: translateY(1px); }
.cal-btn.active {
  background: rgba(48,148,153,.22);
  border-color: rgba(48,148,153,.55);
  color: #309499;
}
.cal-btn-icon { padding: 8px 11px; }
.cal-btn-today {
  background: #309499;
  border-color: #309499;
  color: #fff;
  font-weight: 700;
}
.cal-btn-today:hover { background: #247072; border-color: #247072; }
.cal-btn-holidays {
  background: rgba(230,57,70,.12);
  border-color: rgba(230,57,70,.35);
  color: #e63946;
}
.cal-btn-holidays:hover {
  background: rgba(230,57,70,.22);
  border-color: rgba(230,57,70,.55);
}

/* ── Área del calendario ─────────────────────────────────────── */
#calendar {
  background: #140a50;
  border: 1px solid rgba(48,148,153,.20);
  border-radius: 16px;
  padding: 14px;
  min-height: 660px;
}

/* ── FullCalendar overrides ──────────────────────────────────── */
.fc { color: #fff; font-family: 'Jost', sans-serif !important; }
.fc .fc-toolbar { display: none; }

.fc .fc-col-header-cell-cushion {
  color: #309499;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1.2px;
  text-transform: uppercase;
  padding: 8px 4px !important;
  text-decoration: none;
}
.fc .fc-daygrid-day-number {
  color: rgba(255,255,255,.85);
  text-decoration: none;
  font-weight: 600;
  font-size: 13px;
  padding: 4px 6px !important;
}
.fc-theme-standard td,
.fc-theme-standard th {
  border-color: rgba(48,148,153,.12);
}
.fc-theme-standard .fc-scrollgrid,
.fc-theme-standard .fc-scrollgrid-section,
.fc-theme-standard .fc-scrollgrid-section table,
.fc-theme-standard .fc-view-harness,
.fc .fc-scroller,
.fc .fc-scroller-liquid-absolute,
.fc .fc-daygrid-body,
.fc .fc-timegrid-body {
  background: transparent !important;
}

/* Hoy con teal */
.fc .fc-day-today {
  background: rgba(48,148,153,.08) !important;
}
.fc .fc-day-today .fc-daygrid-day-number {
  background: #309499;
  color: #fff !important;
  border-radius: 50%;
  width: 26px;
  height: 26px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-weight: 800;
  padding: 0 !important;
}

/* Indicador de hora actual */
.fc .fc-timegrid-now-indicator-line {
  border-color: #309499 !important;
}
.fc .fc-timegrid-now-indicator-arrow {
  border-top-color: #309499 !important;
}

/* Eventos */
.fc .fc-event {
  border-radius: 999px !important;
  padding: 2px 8px !important;
  line-height: 1.2 !important;
  font-size: 12px !important;
  border-width: 1px !important;
  border-style: solid !important;
  cursor: pointer !important;
  transition: opacity .15s ease, transform .1s ease !important;
}
.fc .fc-event:hover { opacity: .88 !important; transform: translateY(-1px) !important; }
.fc .fc-event-title,
.fc .fc-event-title-container {
  white-space: nowrap !important;
  overflow: hidden !important;
  text-overflow: ellipsis !important;
  font-weight: 700 !important;
}

/* Colores por CSS vars */
.fc .fc-h-event,
.fc .fc-v-event,
.fc .fc-event {
  background-color: var(--fc-event-bg-color) !important;
  border-color: var(--fc-event-border-color) !important;
  color: var(--fc-event-text-color) !important;
}
.fc .fc-h-event .fc-event-main-frame,
.fc .fc-v-event .fc-event-main-frame,
.fc .fc-event .fc-event-main-frame {
  background-color: var(--fc-event-bg-color) !important;
  border-color: var(--fc-event-border-color) !important;
}
.fc .fc-event .fc-event-main,
.fc .fc-event .fc-event-title,
.fc .fc-event .fc-event-title-container,
.fc .fc-event .fc-event-time {
  color: var(--fc-event-text-color) !important;
}
.fc .fc-daygrid-event-dot,
.fc .fc-list-event-dot {
  border-color: var(--fc-event-bg-color) !important;
}

/* "+X más" link */
.fc .fc-daygrid-more-link {
  font-size: 11px !important;
  font-weight: 700 !important;
  color: #309499 !important;
  padding: 1px 7px !important;
  border-radius: 999px !important;
  background: rgba(48,148,153,.14) !important;
  border: 1px solid rgba(48,148,153,.30) !important;
  text-decoration: none !important;
  margin-top: 2px !important;
}

/* Feriados */
.holiday-day {
  background: rgba(230,57,70,.05) !important;
}
.holiday-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-left: 4px;
  padding: 1px 6px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 700;
  background: rgba(230,57,70,.18);
  border: 1px solid rgba(230,57,70,.35);
  color: #e63946;
  vertical-align: middle;
}
.holiday-dot {
  display: inline-block;
  width: 6px; height: 6px;
  border-radius: 50%;
  background: #e63946;
  flex-shrink: 0;
}

/* ── Vista año (multiMonth) ──────────────────────────────────── */
.fc-multimonth .fc-multimonth-title {
  font-size: 13px !important;
  font-weight: 800 !important;
  letter-spacing: .3px;
  text-transform: capitalize;
  padding: 6px 4px !important;
  color: #fff !important;
}
.fc-multimonth .fc-multimonth-month {
  padding: 10px !important;
  border-radius: 12px;
  background: rgba(12,5,59,.50);
  border: 1px solid rgba(48,148,153,.12);
}
.fc-multimonth .fc-col-header-cell-cushion {
  font-size: 10px !important;
  font-weight: 800 !important;
  letter-spacing: .9px;
  text-transform: uppercase;
  padding: 4px 0 !important;
  color: #309499 !important;
}
.fc-multimonth .fc-daygrid-day-number {
  font-size: 11px !important;
  font-weight: 600 !important;
}
.fc-multimonth .fc-daygrid-day-frame { min-height: 78px !important; }
.fc-multimonth .fc-daygrid-event,
.fc-multimonth .fc-event {
  border-radius: 6px !important;
  padding: 1px 5px !important;
  font-size: 10px !important;
}
.fc-multimonth .fc-daygrid-more-link {
  font-size: 10px !important;
  font-weight: 700 !important;
  color: #309499 !important;
  padding: 1px 5px !important;
  border-radius: 6px !important;
  background: rgba(48,148,153,.14) !important;
  border: 1px solid rgba(48,148,153,.25) !important;
  margin-top: 2px !important;
}

/* Popover */
.fc .fc-popover {
  background: #140a50 !important;
  border: 1px solid rgba(48,148,153,.30) !important;
  border-radius: 12px !important;
  box-shadow: 0 8px 32px rgba(0,0,0,.50) !important;
  max-width: 380px;
}
.fc .fc-popover-header {
  background: rgba(48,148,153,.12) !important;
  border-radius: 11px 11px 0 0 !important;
  color: #fff !important;
  padding: 8px 12px !important;
  font-weight: 700;
}
.fc .fc-popover-close { color: rgba(255,255,255,.65) !important; }
.fc .fc-popover-body {
  max-height: 280px;
  overflow: auto;
  padding: 8px !important;
}
.fc .fc-popover .fc-event {
  border-radius: 8px !important;
  padding: 4px 8px !important;
  font-size: 12px !important;
  margin: 3px 0 !important;
}

/* Eventos — contenido */
.fc-task-title {
  font-weight: 700;
  font-size: 12px;
  line-height: 1.15;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.fc-mini-people {
  margin-top: 2px;
  font-size: 10px;
  opacity: .85;
  white-space: nowrap;
}

/* Evento expandido (día / semana) */
.fc-ev-wrap {
  padding: 2px 0;
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}
.fc-ev-title {
  font-size: 13.5px;
  font-weight: 700;
  line-height: 1.3;
  white-space: normal;
  word-break: break-word;
  color: inherit;
}
.fc-ev-people {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.fc-ev-avatar {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: rgba(255,255,255,0.28);
  border: 1.5px solid rgba(255,255,255,0.45);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
  font-weight: 700;
  flex-shrink: 0;
  color: inherit;
}
.fc-ev-name {
  font-size: 11.5px;
  font-weight: 600;
  opacity: .92;
  white-space: nowrap;
}
.fc-ev-sep {
  width: 3px; height: 3px;
  border-radius: 50%;
  background: rgba(255,255,255,0.45);
  flex-shrink: 0;
}

/* Vista día — evento como card, no píldora */
.fc-dayGridDay-view .fc-event {
  border-radius: 8px !important;
  padding: 6px 12px !important;
  margin: 3px 0 !important;
}
.fc-dayGridDay-view .fc-ev-wrap {
  gap: 4px;
}
.fc-dayGridDay-view .fc-ev-title {
  font-size: 13px;
  font-weight: 700;
}
.fc-dayGridDay-view .fc-ev-avatar {
  width: 22px;
  height: 22px;
  font-size: 10px;
  font-weight: 700;
}
.fc-dayGridDay-view .fc-ev-name {
  font-size: 11.5px;
  font-weight: 600;
}
.fc-dayGridDay-view .fc-ev-people {
  padding-top: 3px;
  border-top: 1px solid rgba(255,255,255,0.20);
}

/* Vista semana — eventos más altos con nombres visibles */
.fc-dayGridWeek-view .fc-event {
  border-radius: 8px !important;
  padding: 4px 8px !important;
}
.fc-dayGridWeek-view .fc-ev-avatar {
  width: 20px;
  height: 20px;
  font-size: 9px;
}
.fc-dayGridWeek-view .fc-ev-name {
  font-size: 11px;
  font-weight: 600;
}

/* ── Modal feriados ───────────────────────────────────────────── */
.fb-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.65);
  display: none;
  z-index: 9999;
  align-items: center;
  justify-content: center;
  padding: 18px;
}
.fb-modal {
  width: min(600px, 100%);
  background: #140a50;
  border: 1px solid rgba(48,148,153,.30);
  border-radius: 16px;
  box-shadow: 0 20px 60px rgba(0,0,0,.60);
  overflow: hidden;
}
.fb-modal-header {
  padding: 16px 20px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-bottom: 1px solid rgba(48,148,153,.15);
  background: rgba(48,148,153,.08);
}
.fb-modal-title {
  font-weight: 800;
  font-size: 15px;
  display: flex;
  align-items: center;
  gap: 8px;
  color: #fff;
}
.fb-modal-close {
  cursor: pointer;
  border: 1px solid rgba(255,255,255,.15);
  background: rgba(255,255,255,.06);
  color: #fff;
  border-radius: 8px;
  padding: 6px 10px;
  font-weight: 700;
  font-family: 'Jost', sans-serif;
  font-size: 13px;
  transition: background .15s ease;
}
.fb-modal-close:hover { background: rgba(255,255,255,.12); }
.fb-modal-body { padding: 18px 20px; }
.fb-modal-body p {
  margin: 0 0 12px;
  color: rgba(255,255,255,.70);
  font-size: 13px;
  line-height: 1.55;
}
.fb-modal-body code {
  background: rgba(48,148,153,.15);
  padding: 2px 7px;
  border-radius: 5px;
  font-size: 12px;
  color: #309499;
}
.fb-modal textarea {
  width: 100%;
  min-height: 180px;
  border-radius: 10px;
  padding: 12px;
  background: rgba(12,5,59,.85);
  color: #fff;
  border: 1px solid rgba(48,148,153,.28);
  outline: none;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 13px;
  transition: border-color .2s ease;
  resize: vertical;
}
.fb-modal textarea:focus {
  border-color: #309499;
  box-shadow: 0 0 0 3px rgba(48,148,153,.18);
}
.fb-modal-footer {
  padding: 14px 20px 18px;
  display: flex;
  gap: 8px;
  justify-content: flex-end;
  border-top: 1px solid rgba(255,255,255,.07);
}

/* ── Responsive ─────────────────────────────────────────────── */
@media (max-width: 768px) {
  .cal-filters { grid-template-columns: repeat(2, 1fr); }
  .fg-search { grid-column: span 2; }
  .cal-nav-bar { flex-direction: column; align-items: flex-start; }
  #calendar { padding: 8px; min-height: 560px; }
  .fc-multimonth .fc-daygrid-day-frame { min-height: 70px !important; }
}
@media (max-width: 480px) {
  .cal-filters { grid-template-columns: 1fr; }
  .fg-search { grid-column: span 1; }
  .cal-legend { gap: 10px; }
}

/* ── Light theme overrides (Brand Guide 2026) ── */
.cal-filter-card {
  background: #FFFFFF;
  border: 1.5px solid #D8E2EE;
}
.cal-filter-title { color: #4a5f82; }
.cal-filters label { color: #4a5f82; }
.cal-filters select,
.cal-filters input[type="text"] {
  background: #F8FAFC;
  border: 1.5px solid #D8E2EE;
  color: #0f1e3d;
  border-radius: 6px;
}
.cal-filters select:focus,
.cal-filters input[type="text"]:focus {
  border-color: #2ec4b6;
  box-shadow: 0 0 0 3px rgba(46,196,182,0.10);
}
.cal-filters select option { background: #fff; color: #0f1e3d; }
.cal-legend {
  background: #FFFFFF;
  border: 1.5px solid #D8E2EE;
  border-radius: 10px;
}
.cal-legend-item { color: #4a5f82; }
.cal-legend-sep { background: #D8E2EE; }
.cal-legend-dot.ok   { background: #10b981; }
.cal-legend-dot.warn { background: #f59e0b; }
.cal-legend-dot.due  { background: #e84545; }
.cal-legend-dot.hol  { background: #e84545; border: none; }
.cal-title { color: #0f1e3d !important; }
.cal-btn {
  border: 1.5px solid #D8E2EE;
  background: #FFFFFF;
  color: #4a5f82;
}
.cal-btn:hover {
  background: #F6F9FC;
  border-color: #2ec4b6;
  color: #1fa99d;
}
.cal-btn.active {
  background: rgba(46,196,182,0.08);
  border-color: rgba(46,196,182,0.40);
  color: #1fa99d;
}
.cal-btn-today {
  background: #2ec4b6;
  border-color: #2ec4b6;
  color: #fff;
}
.cal-btn-today:hover { background: #1fa99d; border-color: #1fa99d; }
.cal-btn-holidays {
  background: #FEE8E8;
  border-color: rgba(232,69,69,0.30);
  color: #e84545;
}
.cal-btn-holidays:hover { background: #fdd4d4; border-color: rgba(232,69,69,0.50); }
#calendar {
  background: #FFFFFF;
  border: 1.5px solid #D8E2EE;
}
.fc { color: #0f1e3d; }
.fc .fc-col-header-cell-cushion { color: #1fa99d; }
.fc .fc-daygrid-day-number { color: #0f1e3d; }
.fc-theme-standard td,
.fc-theme-standard th { border-color: #D8E2EE; }
.fc-theme-standard .fc-scrollgrid { border-color: #D8E2EE; }
.fc .fc-day-today { background: rgba(46,196,182,0.06) !important; }
.fc .fc-day-today .fc-daygrid-day-number {
  background: #2ec4b6;
  color: #fff !important;
}
.fc .fc-timegrid-now-indicator-line { border-color: #2ec4b6 !important; }
.fc .fc-timegrid-now-indicator-arrow { border-top-color: #2ec4b6 !important; }
.fc .fc-daygrid-more-link {
  color: #1fa99d !important;
  background: rgba(46,196,182,0.10) !important;
  border: 1px solid rgba(46,196,182,0.25) !important;
}
.fc .fc-popover {
  background: #FFFFFF !important;
  border: 1.5px solid #D8E2EE !important;
  box-shadow: 0 8px 24px rgba(26,43,94,0.15) !important;
}
.fc .fc-popover-header {
  background: #F8FAFC !important;
  color: #0f1e3d !important;
}
.fc .fc-popover-close { color: #4a5f82 !important; }
.fc-multimonth .fc-multimonth-title { color: #0f1e3d !important; }
.fc-multimonth .fc-multimonth-month {
  background: #F8FAFC;
  border: 1.5px solid #D8E2EE;
}
.holiday-badge {
  background: rgba(232,69,69,0.12);
  border-color: rgba(232,69,69,0.30);
  color: #e84545;
}
.fb-modal {
  background: #FFFFFF;
  border: 1.5px solid #D8E2EE;
  box-shadow: 0 20px 60px rgba(26,43,94,0.20);
}
.fb-modal-header {
  background: #F8FAFC;
  border-bottom-color: #D8E2EE;
}
.fb-modal-title { color: #0f1e3d; }
.fb-modal-close {
  border-color: #D8E2EE;
  background: #fff;
  color: #4a5f82;
}
.fb-modal-close:hover { background: #F6F9FC; }
.fb-modal-body p { color: #4a5f82; }
.fb-modal-body code { background: rgba(46,196,182,0.10); color: #1fa99d; }
.fb-modal textarea {
  background: #F8FAFC;
  color: #0f1e3d;
  border-color: #D8E2EE;
}
.fb-modal textarea:focus { border-color: #2ec4b6; box-shadow: 0 0 0 3px rgba(46,196,182,0.10); }
.fb-modal-footer { border-top-color: #D8E2EE; }
</style>

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-calendar-days"></i> Calendario</h1>
      <p class="page-subtitle">Visualiza las tareas por fecha de vencimiento</p>
    </div>
    <div class="page-actions">
      <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list" class="btn btn-secondary">
        <i class="fa fa-arrow-left"></i> Volver
      </a>
    </div>
  </div>

  <div class="cal-wrap">

    <!-- ── Filtros ─────────────────────────────────────────────── -->
    <div class="cal-filter-card">
      <div class="cal-filter-title">
        <i class="fa fa-sliders"></i> Filtros
      </div>
      <div class="cal-filters">

        <div class="fg">
          <label>Usuario</label>
          <select id="f_uid">
            <option value="0">Todos</option>
            <?php foreach ($usuariosFiltro as $u): ?>
              <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="fg">
          <label>Grupo</label>
          <select id="f_grupo">
            <option value="0">Todos</option>
            <?php if (!empty($grupos) && $grupos instanceof mysqli_result): ?>
              <?php while ($g = $grupos->fetch_assoc()): ?>
                <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></option>
              <?php endwhile; ?>
            <?php endif; ?>
          </select>
        </div>

        <div class="fg">
          <label>Prioridad</label>
          <select id="f_prioridad">
            <option value="">Todas</option>
            <option value="Normal">Normal</option>
            <option value="Importante">Importante</option>
            <option value="Alta">Alta</option>
          </select>
        </div>

        <div class="fg">
          <label>Estado</label>
          <select id="f_estado">
            <option value="" selected>Activas</option>
            <option value="Asignado">Asignado</option>
            <option value="En curso">En curso</option>
            <option value="Listo">Listo</option>
            <option value="Terminado">Terminado</option>
          </select>
        </div>

        <div class="fg">
          <label>Año</label>
          <select id="f_year">
            <option value="0">Todos</option>
            <option value="this">Este año (<?= $anioActual ?>)</option>
            <option value="next">Próximo (<?= $anioActual + 1 ?>)</option>
            <option value="prev">Anterior (<?= $anioActual - 1 ?>)</option>
            <option value="sep" disabled>──────────</option>
            <?php foreach ($anios as $y): ?>
              <option value="<?= (int)$y ?>"><?= (int)$y ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="fg fg-search">
          <label>Buscar</label>
          <input id="f_q" type="text" placeholder="Proyecto, descripción..." autocomplete="off">
        </div>

      </div>
    </div>

    <!-- ── Leyenda de colores ──────────────────────────────────── -->
    <div class="cal-legend">
      <span class="cal-legend-item">
        <span class="cal-legend-dot ok"></span> A tiempo (más de 3 días)
      </span>
      <span class="cal-legend-sep"></span>
      <span class="cal-legend-item">
        <span class="cal-legend-dot warn"></span> Próxima a vencer (≤ 3 días)
      </span>
      <span class="cal-legend-sep"></span>
      <span class="cal-legend-item">
        <span class="cal-legend-dot due"></span> Vencida
      </span>
      <span class="cal-legend-sep"></span>
      <span class="cal-legend-item">
        <span class="cal-legend-dot hol"></span> Feriado
      </span>
      <?php if (in_array($rol_id, [1,2], true)): ?>
        <span class="cal-legend-sep"></span>
        <span class="cal-legend-item" style="color:rgba(255,255,255,.45); font-size:11px;">
          <i class="fa fa-up-down-left-right" style="font-size:10px;"></i> Admin/Líder puede arrastrar tareas
        </span>
      <?php endif; ?>
    </div>

    <!-- ── Barra de navegación ────────────────────────────────── -->
    <div class="cal-nav-bar">
      <div class="cal-nav-left">
        <button class="cal-btn cal-btn-icon" id="btnPrev" title="Anterior">
          <i class="fa fa-chevron-left"></i>
        </button>
        <button class="cal-btn cal-btn-today" id="btnToday">
          <i class="fa fa-circle-dot"></i> Hoy
        </button>
        <button class="cal-btn cal-btn-icon" id="btnNext" title="Siguiente">
          <i class="fa fa-chevron-right"></i>
        </button>
        <div class="cal-title" id="calTitle">—</div>
      </div>

      <div class="cal-nav-right">
        <button class="cal-btn" id="btnYear"><i class="fa fa-calendar"></i> Año</button>
        <button class="cal-btn" id="btnMonth"><i class="fa fa-calendar-days"></i> Mes</button>
        <button class="cal-btn" id="btnWeek"><i class="fa fa-table-cells"></i> Semana</button>
        <button class="cal-btn" id="btnDay"><i class="fa fa-calendar-day"></i> Día</button>
        <button class="cal-btn cal-btn-holidays" id="btnHolidays">
          <i class="fa fa-umbrella-beach"></i> Feriados
        </button>
      </div>
    </div>

    <!-- ── Calendario ─────────────────────────────────────────── -->
    <div id="calendar"></div>

  </div>
</div><!-- /page-wrap -->

<!-- ── Modal feriados ─────────────────────────────────────────── -->
<div class="fb-modal-backdrop" id="holidaysModal">
  <div class="fb-modal">
    <div class="fb-modal-header">
      <div class="fb-modal-title">
        <i class="fa fa-umbrella-beach"></i> Feriados
      </div>
      <button type="button" class="fb-modal-close" id="holidaysClose">
        <i class="fa fa-xmark"></i>
      </button>
    </div>
    <div class="fb-modal-body">
      <p>
        Ingresa un feriado por línea con el formato
        <code>YYYY-MM-DD|Nombre del feriado</code>.
        Los feriados se guardan en tu navegador.
      </p>
      <textarea id="holidaysText" placeholder="2026-01-01|Año Nuevo&#10;2026-05-01|Día del Trabajador&#10;2026-09-18|Independencia"></textarea>
    </div>
    <div class="fb-modal-footer">
      <button type="button" class="cal-btn cal-btn-holidays" id="holidaysClear">
        <i class="fa fa-trash"></i> Limpiar
      </button>
      <button type="button" class="cal-btn" id="holidaysCancel">Cancelar</button>
      <button type="button" class="cal-btn cal-btn-today" id="holidaysSave">
        <i class="fa fa-save"></i> Guardar
      </button>
    </div>
  </div>
</div>

<script>
(function(){
  var rolId = <?= (int)$rol_id ?>;
  var canMove = (rolId === 1 || rolId === 2);
  var csrf = "<?= csrf_token() ?>";

  var calendarEl = document.getElementById('calendar');
  var titleEl    = document.getElementById('calTitle');
  var btnPrev    = document.getElementById('btnPrev');
  var btnNext    = document.getElementById('btnNext');
  var btnToday   = document.getElementById('btnToday');
  var btnYear    = document.getElementById('btnYear');
  var btnMonth   = document.getElementById('btnMonth');
  var btnWeek    = document.getElementById('btnWeek');
  var btnDay     = document.getElementById('btnDay');
  var btnHolidays = document.getElementById('btnHolidays');

  /* ── Persistencia filtros ────────────────────────────────────── */
  var LS_KEY = 'fbros_calendar_filters_v3';
  function loadFilters(){ try { return JSON.parse(localStorage.getItem(LS_KEY) || '{}'); } catch(e){ return {}; } }
  function saveFilters(){
    var obj = {};
    ['f_uid','f_grupo','f_prioridad','f_estado','f_year','f_q'].forEach(function(id){
      var el = document.getElementById(id);
      if (el) obj[id] = el.value;
    });
    try { localStorage.setItem(LS_KEY, JSON.stringify(obj)); } catch(e){}
  }
  var saved = loadFilters();
  Object.keys(saved).forEach(function(id){
    var el = document.getElementById(id);
    if (el && saved[id] !== undefined && saved[id] !== null) el.value = saved[id];
  });

  /* ── Persistencia vista y fecha ─────────────────────────────── */
  var VIEW_KEY = 'fbros_calendar_last_view_v2';
  var DATE_KEY = 'fbros_calendar_last_date_v2';
  function loadLastView(){
    var v = localStorage.getItem(VIEW_KEY) || 'dayGridWeek';
    if (v === 'timeGridDay') v = 'dayGridDay'; // migrar vista guardada
    return v;
  }
  function saveLastView(v){ try{ localStorage.setItem(VIEW_KEY, v); }catch(e){} }
  function loadLastDate(){
    var raw = localStorage.getItem(DATE_KEY);
    if (!raw) return null;
    var d = new Date(raw);
    return isNaN(d.getTime()) ? null : d;
  }
  function saveLastDate(d){
    try{ if (d && d.toISOString) localStorage.setItem(DATE_KEY, d.toISOString()); }catch(e){}
  }

  /* ── Feriados ───────────────────────────────────────────────── */
  var HOL_KEY = 'fbros_calendar_holidays_v1';
  function loadHolidays(){ try { return JSON.parse(localStorage.getItem(HOL_KEY) || '{}') || {}; } catch(e){ return {}; } }
  function saveHolidays(map){ try { localStorage.setItem(HOL_KEY, JSON.stringify(map || {})); } catch(e){} }
  var holidays = loadHolidays();

  function normalizeDateStr(s){
    var t = String(s || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(t)) return null;
    return t;
  }
  function parseHolidaysText(text){
    var map = {};
    var lines = String(text || '').split(/\r?\n/);
    for (var i=0;i<lines.length;i++){
      var l = lines[i].trim();
      if (!l) continue;
      var parts = l.split('|');
      var d = normalizeDateStr(parts[0] || '');
      if (!d) continue;
      var name = (parts.slice(1).join('|') || '').trim() || 'Feriado';
      map[d] = name;
    }
    return map;
  }
  function holidaysToText(map){
    var keys = Object.keys(map || {}).sort();
    return keys.map(function(d){ return d + '|' + map[d]; }).join('\n');
  }
  function isHoliday(dateStr){ return !!(dateStr && holidays && holidays[dateStr]); }
  function holidayName(dateStr){ return (dateStr && holidays && holidays[dateStr]) ? holidays[dateStr] : ''; }

  function applyHolidayToDayCell(dateStr, el){
    if (!dateStr || !el) return;
    if (!isHoliday(dateStr)) return;
    el.classList.add('holiday-day');
    var dayNum = el.querySelector('.fc-daygrid-day-number');
    if (dayNum && !dayNum.querySelector('.holiday-badge')){
      var b = document.createElement('span');
      b.className = 'holiday-badge';
      b.innerHTML = '<span class="holiday-dot"></span>';
      b.title = holidayName(dateStr) || 'Feriado';
      dayNum.appendChild(b);
    }
    el.title = (el.title ? (el.title + ' • ') : '') + 'Feriado: ' + (holidayName(dateStr) || 'Feriado');
  }

  /* ── Filtro año ─────────────────────────────────────────────── */
  function getYearSelected(){
    var v = document.getElementById('f_year').value;
    var nowY = new Date().getFullYear();
    if (v === 'this') return nowY;
    if (v === 'next') return nowY + 1;
    if (v === 'prev') return nowY - 1;
    var n = parseInt(v, 10);
    if (!isNaN(n) && n > 1900) return n;
    return null;
  }

  /* ── URL eventos ────────────────────────────────────────────── */
  function buildEventsUrl(info){
    var uid = document.getElementById('f_uid').value;
    var gid = document.getElementById('f_grupo').value;
    var pr  = document.getElementById('f_prioridad').value;
    var es  = document.getElementById('f_estado').value;
    var params = new URLSearchParams();
    params.set('action', 'calendar_events');
    params.set('start', info.startStr.slice(0,10));
    params.set('end', info.endStr.slice(0,10));
    if (uid && uid !== '0') params.set('uid', uid);
    if (gid && gid !== '0') params.set('grupo_id', gid);
    if (pr) params.set('prioridad', pr);
    if (es !== '') params.set('estado', es);
    return '/SystemFntsBro/app/controllers/TareasController.php?' + params.toString();
  }

  /* ── Colores por fecha ──────────────────────────────────────── */
  function eventEndRealDate(ev){
    if (ev.end){
      var d = new Date(ev.end);
      if (ev.allDay) d = new Date(d.getTime() - 24*60*60*1000);
      return new Date(d.getFullYear(), d.getMonth(), d.getDate());
    }
    if (ev.start){
      var s = new Date(ev.start);
      return new Date(s.getFullYear(), s.getMonth(), s.getDate());
    }
    return null;
  }
  function daysBetween(a, b){
    return Math.floor((b.getTime() - a.getTime()) / (24*60*60*1000));
  }
  function colorByDueDate(ev){
    var today = new Date();
    today = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    var end = eventEndRealDate(ev);
    if (!end) return { bg:'#90be6d', bd:'#6a9a50', tx:'#fff' };
    var diff = daysBetween(today, end);
    if (diff < 0)  return { bg:'#e63946', bd:'#b82e3a', tx:'#fff' };
    if (diff <= 3) return { bg:'#fca311', bd:'#c8820d', tx:'#fff' };
    return { bg:'#90be6d', bd:'#6a9a50', tx:'#fff' };
  }
  function applyColorsToEl(c, el){
    if (!el || !c || !c.bg) return;
    el.style.setProperty('--fc-event-bg-color',     c.bg,          'important');
    el.style.setProperty('--fc-event-border-color', c.bd || c.bg,  'important');
    el.style.setProperty('--fc-event-text-color',   c.tx || '#fff','important');
    el.style.setProperty('background-color', c.bg,         'important');
    el.style.setProperty('border-color',     c.bd || c.bg, 'important');
    el.style.setProperty('color',            c.tx || '#fff','important');
    var targets = el.querySelectorAll(
      '.fc-event-main-frame, .fc-event-main, .fc-event-title-container, .fc-event-title, .fc-event-time'
    );
    targets.forEach(function(n){
      n.style.setProperty('background-color', c.bg,         'important');
      n.style.setProperty('border-color',     c.bd || c.bg, 'important');
      n.style.setProperty('color',            c.tx || '#fff','important');
    });
    var dot = el.querySelector('.fc-daygrid-event-dot, .fc-list-event-dot');
    if (dot) dot.style.setProperty('border-color', c.bg, 'important');
  }

  /* ── Utilidades UI ──────────────────────────────────────────── */
  function updateTitle(cal){
    titleEl.textContent = (cal && cal.view && cal.view.title) ? cal.view.title : 'Calendario';
  }
  function syncActiveButtons(cal){
    var v = (cal && cal.view) ? cal.view.type : '';
    [btnYear, btnMonth, btnWeek, btnDay].forEach(function(b){ if(b) b.classList.remove('active'); });
    var map = { multiMonthYear: btnYear, dayGridMonth: btnMonth, dayGridWeek: btnWeek, dayGridDay: btnDay };
    if (map[v]) map[v].classList.add('active');
  }

  /* ── Modal feriados ─────────────────────────────────────────── */
  var modal = document.getElementById('holidaysModal');
  var txt   = document.getElementById('holidaysText');
  document.getElementById('holidaysClose').addEventListener('click', function(){ modal.style.display = 'none'; });
  document.getElementById('holidaysCancel').addEventListener('click', function(){ modal.style.display = 'none'; });
  modal.addEventListener('click', function(e){ if (e.target === modal) modal.style.display = 'none'; });
  document.getElementById('holidaysClear').addEventListener('click', function(){ txt.value = ''; });
  btnHolidays.addEventListener('click', function(){
    txt.value = holidaysToText(holidays);
    modal.style.display = 'flex';
    setTimeout(function(){ txt.focus(); }, 30);
  });
  document.getElementById('holidaysSave').addEventListener('click', function(){
    holidays = parseHolidaysText(txt.value);
    saveHolidays(holidays);
    modal.style.display = 'none';
    refreshAll(true);
  });

  /* ── FullCalendar ───────────────────────────────────────────── */
  var calendar = new FullCalendar.Calendar(calendarEl, {
    initialView: loadLastView(),
    initialDate: loadLastDate() || undefined,
    firstDay: 1,
    locale: 'es',

    dayHeaderContent: function(arg){
      var t = (arg.text || '').replace(/\./g,'').replace(/,/g,'');
      return t.toUpperCase();
    },

    height: "calc(100vh - 400px)",
    expandRows: true,
    nowIndicator: true,
    navLinks: true,
    headerToolbar: false,

    views: {
      dayGridMonth:   { dayMaxEventRows: 3, dayMaxEvents: true },
      dayGridWeek:    { dayMaxEventRows: false, dayMaxEvents: false },
      dayGridDay:     { dayMaxEventRows: false, dayMaxEvents: false },
      multiMonthYear: {
        type: 'multiMonth',
        duration: { years: 1 },
        multiMonthMaxColumns: 2,
        showNonCurrentDates: false,
        dayMaxEventRows: 2,
        dayMaxEvents: true
      }
    },

    dayMaxEvents: true,
    dayMaxEventRows: 3,
    eventMaxStack: 99,
    moreLinkClick: 'popover',
    moreLinkText: function(n){ return n + ' más'; },

    eventContent: function(arg){
      var v     = (arg.view && arg.view.type) ? arg.view.type : '';
      var title = (arg.event.title || '').trim();
      var parts = (arg.event.extendedProps && arg.event.extendedProps.participantes)
        ? arg.event.extendedProps.participantes : [];
      if (!Array.isArray(parts)) parts = [];

      // Vista mes / año: compacto
      if (v === 'dayGridMonth' || v === 'multiMonthYear'){
        var short = title; // CSS recorta con ellipsis si no cabe
        var html = '<div class="fc-event-title">' + short + '</div>';
        if (parts.length) html += '<div class="fc-mini-people"><i class="fa fa-user" style="font-size:9px;"></i> ' + parts.length + '</div>';
        return { html: html };
      }

      // Vista semana: título completo (CSS recorta con ellipsis si no cabe) + avatar + primer nombre
      if (v === 'dayGridWeek'){
        var short2 = title; // sin truncado en JS — CSS maneja el overflow
        var pHtml = '';
        if (parts.length){
          pHtml = '<div class="fc-ev-people" style="margin-top:4px;">';
          for (var i=0; i<Math.min(parts.length, 3); i++){
            var ini = (parts[i]||'?').trim().charAt(0).toUpperCase();
            var firstName = (parts[i]||'').trim().split(' ')[0];
            if (i > 0) pHtml += '<span class="fc-ev-sep"></span>';
            pHtml += '<span class="fc-ev-avatar" title="'+parts[i]+'">'+ini+'</span>';
            pHtml += '<span class="fc-ev-name">'+firstName+'</span>';
          }
          if (parts.length > 3) pHtml += '<span class="fc-ev-sep"></span><span class="fc-ev-name">+' + (parts.length-3) + '</span>';
          pHtml += '</div>';
        }
        return { html: '<div class="fc-task-title">'+short2+'</div>'+pHtml };
      }

      // Vista día (dayGridDay): card expandida
      var peopleHtml = '';
      if (parts.length){
        peopleHtml = '<div class="fc-ev-people">';
        for (var j=0; j<parts.length; j++){
          var ini2 = (parts[j]||'?').trim().charAt(0).toUpperCase();
          if (j > 0) peopleHtml += '<span class="fc-ev-sep"></span>';
          peopleHtml += '<span class="fc-ev-avatar" title="'+parts[j]+'">'+ini2+'</span>';
          peopleHtml += '<span class="fc-ev-name">'+parts[j]+'</span>';
        }
        peopleHtml += '</div>';
      }
      return { html: '<div class="fc-ev-wrap"><div class="fc-ev-title">'+title+'</div>'+peopleHtml+'</div>' };
    },

    events: function(info, success, fail){
      fetch(buildEventsUrl(info), { credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(data){ success(data); })
        .catch(function(err){ fail(err); });
    },

    editable: canMove,
    eventDurationEditable: canMove,

    dayCellDidMount: function(arg){
      var dateStr = arg.date.toISOString().slice(0,10);
      applyHolidayToDayCell(dateStr, arg.el);
    },

    datesSet: function(){
      var vt = calendar.view.type;
      // En semana/día: altura automática para mostrar TODAS las tareas sin truncar
      if (vt === 'dayGridWeek' || vt === 'dayGridDay') {
        calendar.setOption('height', 'auto');
        calendar.setOption('expandRows', false);
      } else {
        calendar.setOption('height', 'calc(100vh - 400px)');
        calendar.setOption('expandRows', true);
      }
      saveLastView(vt);
      saveLastDate(calendar.getDate());
      updateTitle(calendar);
      syncActiveButtons(calendar);
      setTimeout(function(){ try { calendar.updateSize(); } catch(e){} }, 30);
    },

    eventDrop: function(info){
      if (!canMove) return;
      var fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('tarea_id', info.event.id);
      fd.append('start', info.event.startStr.slice(0,10));
      fd.append('end_exclusive', info.event.endStr ? info.event.endStr.slice(0,10) : info.event.startStr.slice(0,10));
      fetch('/SystemFntsBro/app/controllers/TareasController.php?action=calendar_move', {
        method: 'POST', body: fd, credentials: 'same-origin'
      })
      .then(function(r){ return r.text(); })
      .then(function(t){ if (String(t).trim() !== 'OK') { info.revert(); alert('No se pudo mover la tarea.'); } })
      .catch(function(){ info.revert(); alert('Error moviendo la tarea.'); });
    },

    eventResize: function(info){
      if (!canMove) return;
      var fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('tarea_id', info.event.id);
      fd.append('start', info.event.startStr.slice(0,10));
      fd.append('end_exclusive', info.event.endStr ? info.event.endStr.slice(0,10) : info.event.startStr.slice(0,10));
      fetch('/SystemFntsBro/app/controllers/TareasController.php?action=calendar_move', {
        method: 'POST', body: fd, credentials: 'same-origin'
      })
      .then(function(r){ return r.text(); })
      .then(function(t){ if (String(t).trim() !== 'OK') { info.revert(); alert('No se pudo actualizar fechas.'); } })
      .catch(function(){ info.revert(); alert('Error actualizando fechas.'); });
    },

    eventClick: function(info){
      if (info.event.url){
        window.location.href = info.event.url;
        info.jsEvent.preventDefault();
      }
    },

    eventDidMount: function(arg){
      var p     = arg.event.extendedProps || {};
      var parts = (p.participantes && Array.isArray(p.participantes)) ? p.participantes : [];
      var tt = [
        'Estado: '      + (p.estado    || '-'),
        'Prioridad: '   + (p.prioridad || '-'),
        'Grupo: '       + (p.grupo     || '-'),
        'Subtareas: '   + ((p.subtareas_count !== undefined) ? p.subtareas_count : 0),
        'Participantes: ' + (parts.length ? parts.join(', ') : '-')
      ].join(' • ');
      arg.el.setAttribute('title', tt);

      var colors = colorByDueDate(arg.event);
      applyColorsToEl(colors, arg.el);

      var q = (document.getElementById('f_q').value || '').trim().toLowerCase();
      if (q){
        var t = (arg.event.title || '').toLowerCase();
        if (t.indexOf(q) === -1) arg.el.style.display = 'none';
      }
    }
  });

  calendar.render();
  updateTitle(calendar);
  syncActiveButtons(calendar);

  /* ── Controles ──────────────────────────────────────────────── */
  btnPrev.addEventListener('click',  function(){ calendar.prev(); });
  btnNext.addEventListener('click',  function(){ calendar.next(); });
  btnToday.addEventListener('click', function(){ calendar.today(); });

  function safeChangeView(viewName){
    try{
      calendar.changeView(viewName);
      setTimeout(function(){ try{ calendar.updateSize(); }catch(e){} }, 50);
    } catch(e){
      alert('Vista no disponible: ' + viewName);
      console.error(e);
    }
  }
  btnYear.addEventListener('click',  function(){ safeChangeView('multiMonthYear'); });
  btnMonth.addEventListener('click', function(){ safeChangeView('dayGridMonth'); });
  btnWeek.addEventListener('click',  function(){ safeChangeView('dayGridWeek'); });
  btnDay.addEventListener('click',   function(){ safeChangeView('dayGridDay'); });

  /* ── Refresh ────────────────────────────────────────────────── */
  function refreshAll(hard){
    saveFilters();
    holidays = loadHolidays();
    if (hard) { try { calendar.removeAllEvents(); } catch(e){} }
    calendar.refetchEvents();
    updateTitle(calendar);
    syncActiveButtons(calendar);
    setTimeout(function(){ try{ calendar.updateSize(); }catch(e){} }, 30);
  }

  ['f_uid','f_grupo','f_prioridad','f_estado'].forEach(function(id){
    var el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('change', function(){ refreshAll(true); });
  });

  document.getElementById('f_year').addEventListener('change', function(){
    saveFilters();
    var y = getYearSelected();
    if (y) calendar.gotoDate(String(y) + '-01-01');
    refreshAll(true);
  });

  var qTimer = null;
  document.getElementById('f_q').addEventListener('input', function(){
    saveFilters();
    clearTimeout(qTimer);
    qTimer = setTimeout(function(){ refreshAll(true); }, 200);
  });

})();
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
