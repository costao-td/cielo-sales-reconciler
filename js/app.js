(function (global) {
  "use strict";

  const CieloApp = (global.CieloApp = global.CieloApp || {});
  const SHIFT_STORAGE_KEY = "cielo_frontdesk_shift_v1";
  const THEME_STORAGE_KEY = "cielo_frontdesk_theme_v1";
  const POLL_INTERVAL_MS = 4000;

  let store = null;
  let activeTab = "today"; // "today" | "history"
  let selectedHistoryDate = null; // null (overview) | "YYYY-MM-DD" (detail)

  let todayData = null;
  let historyDayData = null;
  let historyDaysList = [];
  let selectedHistoryMonth = "auto"; // "auto" | "all" | "YYYY-MM"
  let shiftContext = {
    enabled: false,
    authorized: true,
    registered: true,
    client_ip: "local",
    station: null,
    station_label: "",
    default_shift: "Faturamento",
    active_shift: "Faturamento",
    role: "open",
    can_write: true,
    can_switch_freely: true,
    can_override_locks: true,
    can_manage_stations: false,
    available_shifts: ["Faturamento", "Recepção", "Leitura"],
  };
  let appDataLoaded = false;

  let currentShift = "Faturamento";
  let currentTheme = "light";
  let currentFilter = "all";
  let searchQuery = "";
  let latestImportId = null;

  let histSearchTimer = null;
  let pollTimer = null;
  let toastTimer = null;
  let isSyncing = false;
  let dragDepth = 0;

  const els = {};

  function cacheElements() {
    const ids = [
      "unregisteredGate",
      "gateIpLabel",
      "gatePinForm",
      "gatePinInput",
      "btnGatePin",
      "gateErrorMsg",
      "gateRegisterForm",
      "gateAuthorizedNote",
      "gateShiftSelect",
      "gateLabelInput",
      "btnGateRegister",
      "btnGateTempAdmin",
      "appShell",
      "syncBadge",
      "syncText",
      "dayBadgeLabel",
      "directShiftToggle",
      "btnSmartAccess",
      "smartPillText",
      "smartPillTag",
      "btnLockShift",
      "btnTheme",
      "themeIcon",
      "tabToday",
      "tabHistory",
      "historyCountBadge",
      "workspaceActions",
      "fileInput",
      "btnImport",
      "btnImportLabel",
      "btnRefresh",
      "btnPrint",
      "btnExcel",
      "historyOverviewSection",
      "btnRefreshHistory",
      "histGlobalSearch",
      "histGlobalStatus",
      "histGlobalShift",
      "histSearchResultsCard",
      "histSearchSummary",
      "btnClearHistSearch",
      "histSearchBody",
      "historyEmptyState",
      "historyMonthBar",
      "historyMonthSummary",
      "histMonthFilter",
      "historyDaysGrid",
      "workspaceSection",
      "historyDetailBanner",
      "btnBackToHistory",
      "historyDetailTitle",
      "historyDetailSubtitle",
      "mergeBanner",
      "mergeFileMeta",
      "mergeStats",
      "btnCloseMergeBanner",
      "kpiTotalCount",
      "kpiTotalValue",
      "kpiDayInfo",
      "kpiIgnoredInfo",
      "kpiDoneCount",
      "kpiDoneValue",
      "kpiProgressBar",
      "kpiShiftSplit",
      "kpiPendingCount",
      "kpiPendingValue",
      "activeShiftInline",
      "cntAll",
      "cntPending",
      "cntDone",
      "searchInput",
      "visibleRowsNote",
      "emptyState",
      "btnEmptyImport",
      "tableWrap",
      "tableHead",
      "tableBody",
      "importLogBar",
      "dropOverlay",
      "dropOverlaySub",
      "accessModal",
      "accessStationInfo",
      "btnCloseAccess",
      "pinUnlockForm",
      "pinInput",
      "btnSubmitPin",
      "pinErrorMsg",
      "modalResetRow",
      "modalCurrentMode",
      "btnModalLock",
      "stationsAdminSection",
      "stationForm",
      "stationIpInput",
      "stationShiftSelect",
      "stationLabelInput",
      "btnSaveStation",
      "stationsList",
      "toast",
      "toastIcon",
      "toastText",
      "printMeta",
      "printTotal",
      "printTableHead",
      "printTableBody",
    ];
    ids.forEach((id) => {
      els[id] = document.getElementById(id);
    });
  }

  function isViewingHistoryDetail() {
    return activeTab === "history" && Boolean(selectedHistoryDate);
  }

  function getActiveWorkspaceData() {
    if (isViewingHistoryDetail()) {
      return historyDayData;
    }
    return todayData || CieloApp.store.createEmptyDay();
  }

  function showToast(message, type) {
    els.toast.classList.remove("hidden", "toast-success", "toast-error");
    if (type === "error") {
      els.toast.classList.add("toast-error");
      els.toastIcon.textContent = "!";
    } else if (type === "success") {
      els.toast.classList.add("toast-success");
      els.toastIcon.textContent = "✓";
    } else {
      els.toastIcon.textContent = "✓";
    }
    els.toastText.textContent = message;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      els.toast.classList.add("hidden");
    }, 2000);
  }

  function setSyncStatus(state, label) {
    els.syncBadge.classList.remove("sync-online", "sync-offline", "sync-error");
    els.syncBadge.classList.add("sync-" + state);
    els.syncText.textContent = label;
  }

  function loadInitialTheme() {
    try {
      const saved = localStorage.getItem(THEME_STORAGE_KEY);
      if (saved === "dark" || saved === "light") return saved;
    } catch (_) {
      // ignora erro de storage
    }
    if (global.matchMedia && global.matchMedia("(prefers-color-scheme: dark)").matches) {
      return "dark";
    }
    return "light";
  }

  function applyTheme(theme, persist) {
    currentTheme = theme === "dark" ? "dark" : "light";
    document.documentElement.setAttribute("data-theme", currentTheme);
    if (persist) {
      try {
        localStorage.setItem(THEME_STORAGE_KEY, currentTheme);
      } catch (_) {
        // ignora erro de storage
      }
    }
    if (currentTheme === "dark") {
      els.themeIcon.textContent = "☀️";
      els.btnTheme.title = "Mudar para tema claro";
    } else {
      els.themeIcon.textContent = "🌙";
      els.btnTheme.title = "Mudar para tema escuro";
    }
  }

  function loadInitialShift() {
    try {
      const saved = localStorage.getItem(SHIFT_STORAGE_KEY);
      if (saved === "Faturamento" || saved === "Recepção") {
        return saved;
      }
    } catch (_) {
      // ignora erro de storage
    }
    return new Date().getHours() >= 18 ? "Recepção" : "Faturamento";
  }

  function setShift(shift, announce) {
    currentShift = shift === "Recepção" ? "Recepção" : "Faturamento";
    if (!shiftContext.enabled) {
      try {
        localStorage.setItem(SHIFT_STORAGE_KEY, currentShift);
      } catch (_) {
        // ignora erro de storage
      }
    }
    renderShiftControls();
    if (announce) {
      showToast(`Turno ativo: ${currentShift}`, "success");
    }
  }

  function renderShiftControls() {
    const lockedMode = Boolean(shiftContext.enabled);
    const canSwitchFreely = !lockedMode || Boolean(shiftContext.can_switch_freely);
    const role = shiftContext.role;
    const isAdmin = lockedMode && role === "admin";
    const isSup = lockedMode && role === "supervisor";
    const isReadOnly = lockedMode && !shiftContext.can_write;
    const isElevated = lockedMode && (isAdmin || isSup || role === "shift_override");

    // Botões diretos: visíveis no modo livre (sem shift_config) ou no Modo Admin
    els.directShiftToggle.classList.toggle("hidden", lockedMode && !canSwitchFreely);
    document.querySelectorAll(".shift-btn").forEach((btn) => {
      const btnShift = btn.dataset.shift;
      btn.classList.toggle("active", btnShift === currentShift);
      btn.textContent = btnShift;
      btn.title = `Turno ${btnShift}`;
    });

    // Pílula compacta: visível quando travas por IP/PIN estão ativas
    els.btnSmartAccess.classList.toggle("hidden", !lockedMode);
    const stationNickname =
      shiftContext.station &&
      shiftContext.station.label &&
      shiftContext.station.shift === currentShift
        ? shiftContext.station.label
        : "";
    els.smartPillText.textContent = isAdmin
      ? "Admin"
      : stationNickname || currentShift || "Acesso";

    els.smartPillTag.classList.remove("hidden", "tag-admin", "tag-supervisor", "tag-readonly");
    if (isAdmin) {
      els.smartPillTag.textContent = "Modo Livre";
      els.smartPillTag.classList.add("tag-admin");
    } else if (isSup) {
      els.smartPillTag.textContent = "Supervisor";
      els.smartPillTag.classList.add("tag-supervisor");
    } else if (isReadOnly) {
      els.smartPillTag.textContent = "Somente Leitura";
      els.smartPillTag.classList.add("tag-readonly");
    } else if (role === "shift_override") {
      els.smartPillTag.textContent = "PIN";
    } else {
      els.smartPillTag.classList.add("hidden");
    }

    els.btnLockShift.classList.toggle("hidden", !isElevated);
    els.btnImport.classList.toggle("hidden", isReadOnly);
    els.btnEmptyImport.classList.toggle("hidden", isReadOnly);
    els.activeShiftInline.textContent = isReadOnly
      ? "Somente Leitura"
      : stationNickname
        ? `${stationNickname} (${currentShift})`
        : currentShift;
  }

  function updateGateVisibility() {
    const blocked = Boolean(shiftContext.enabled) && !shiftContext.authorized;
    els.unregisteredGate.classList.toggle("hidden", !blocked);
    els.appShell.classList.toggle("hidden", blocked);

    if (blocked) {
      els.gateIpLabel.textContent = shiftContext.client_ip || "--";
      const canReg = Boolean(shiftContext.can_manage_stations);
      els.gateRegisterForm.classList.toggle("hidden", !canReg);
      els.btnGateTempAdmin.classList.toggle("hidden", shiftContext.role !== "admin");
    }
  }

  function applyShiftContext(ctx) {
    if (!ctx) return;
    shiftContext = ctx;
    if (ctx.enabled) {
      currentShift = ctx.active_shift || ctx.default_shift || "Leitura";
    }
    updateGateVisibility();
    renderShiftControls();
    if (!ctx.enabled || ctx.authorized) {
      renderWorkspace();
    }
  }

  async function refreshShiftContext() {
    try {
      const ctx = await store.getShiftContext();
      applyShiftContext(ctx);
    } catch (_) {
      // mantém contexto atual
    }
  }

  async function loadStationsInModal() {
    const utils = CieloApp.utils;
    if (!shiftContext.can_manage_stations) {
      els.stationsAdminSection.classList.add("hidden");
      return;
    }

    els.stationsAdminSection.classList.remove("hidden");
    if (!els.stationIpInput.value.trim() && shiftContext.client_ip) {
      els.stationIpInput.value = shiftContext.client_ip;
    }

    try {
      const data = await store.listStations();
      const stations = data.stations || [];
      if (stations.length === 0) {
        els.stationsList.innerHTML =
          '<p class="muted-text">Nenhuma estação cadastrada ainda. Use o formulário acima para associar este IP a um perfil.</p>';
        return;
      }

      els.stationsList.innerHTML = stations
        .map((st) => {
          const isThisPc = st.ip === shiftContext.client_ip;
          return `
            <div class="station-row">
              <div class="station-row-info">
                <span class="station-ip">${utils.escapeHtml(st.ip)}</span>
                <span class="status-badge badge-new">${utils.escapeHtml(st.shift)}</span>
                ${st.label ? `<span>${utils.escapeHtml(st.label)}</span>` : ""}
                ${isThisPc ? '<span class="muted-text">(este PC)</span>' : ""}
              </div>
              <button type="button" class="btn btn-ghost btn-sm" data-delete-station-ip="${utils.escapeHtml(st.ip)}" title="Remover estação">×</button>
            </div>
          `;
        })
        .join("");
    } catch (err) {
      els.stationsList.innerHTML = `<p class="pin-error">${utils.escapeHtml(err.message || "Erro ao carregar estações.")}</p>`;
    }
  }

  async function openAccessModal() {
    const stationLabel = shiftContext.station
      ? `${shiftContext.station.shift}${shiftContext.station.label ? " · " + shiftContext.station.label : ""}`
      : `Não cadastrado (padrão: ${shiftContext.default_shift})`;
    els.accessStationInfo.textContent = `IP ${shiftContext.client_ip} · Perfil do IP: ${stationLabel}`;

    const role = shiftContext.role;
    const isElevated =
      Boolean(shiftContext.enabled) &&
      (role === "admin" || role === "supervisor" || role === "shift_override");
    els.modalResetRow.classList.toggle("hidden", !isElevated);
    if (isElevated) {
      els.modalCurrentMode.textContent =
        role === "admin"
          ? "Ativo: Admin (Modo Livre)"
          : role === "supervisor"
            ? `Ativo: Supervisor (${currentShift})`
            : `Ativo: Turno ${currentShift} (PIN)`;
    }

    els.pinInput.value = "";
    els.pinErrorMsg.classList.add("hidden");
    els.stationIpInput.value = shiftContext.client_ip || "";
    els.stationShiftSelect.value =
      (shiftContext.station && shiftContext.station.shift) || shiftContext.active_shift || "Faturamento";
    els.stationLabelInput.value = (shiftContext.station && shiftContext.station.label) || "";

    els.accessModal.classList.remove("hidden");
    await loadStationsInModal();
    els.pinInput.focus();
  }

  function closeAccessModal() {
    els.accessModal.classList.add("hidden");
    els.pinInput.value = "";
    els.pinErrorMsg.classList.add("hidden");
  }

  function getValorBrutoColIdx(headers) {
    return (headers || []).findIndex(
      (h) => String(h || "").trim().toUpperCase() === "VALOR BRUTO"
    );
  }

  function getTidColIdx(headers) {
    return (headers || []).findIndex(
      (h) => String(h || "").trim().toUpperCase() === "TID"
    );
  }

  // =========================================================
  // NAVEGAÇÃO ENTRE ABAS (CONFERÊNCIA DO DIA vs HISTÓRICO)
  // =========================================================

  function updateViewVisibility() {
    const inHistoryOverview = activeTab === "history" && !selectedHistoryDate;
    const inHistoryDetail = isViewingHistoryDetail();

    els.tabToday.classList.toggle("active", activeTab === "today");
    els.tabToday.setAttribute("aria-selected", activeTab === "today" ? "true" : "false");
    els.tabHistory.classList.toggle("active", activeTab === "history");
    els.tabHistory.setAttribute("aria-selected", activeTab === "history" ? "true" : "false");

    els.historyOverviewSection.classList.toggle("hidden", !inHistoryOverview);
    els.workspaceSection.classList.toggle("hidden", inHistoryOverview);
    els.workspaceActions.classList.toggle("hidden", inHistoryOverview);
    els.historyDetailBanner.classList.toggle("hidden", !inHistoryDetail);
  }

  async function switchTab(tab) {
    activeTab = tab === "history" ? "history" : "today";
    if (activeTab === "today") {
      selectedHistoryDate = null;
      historyDayData = null;
      els.mergeBanner.classList.add("hidden");
      updateViewVisibility();
      await loadToday({ silent: false, useSinceVersion: false });
      renderWorkspace();
    } else {
      selectedHistoryDate = null;
      historyDayData = null;
      els.mergeBanner.classList.add("hidden");
      updateViewVisibility();
      await loadHistoryOverview();
    }
  }

  async function openHistoryDate(saleDate) {
    activeTab = "history";
    selectedHistoryDate = saleDate;
    currentFilter = "all";
    searchQuery = "";
    els.searchInput.value = "";
    els.mergeBanner.classList.add("hidden");
    updateViewVisibility();
    await loadHistoryDetail(saleDate, { silent: false, useSinceVersion: false });
  }

  async function backToHistoryOverview() {
    selectedHistoryDate = null;
    historyDayData = null;
    els.mergeBanner.classList.add("hidden");
    updateViewVisibility();
    await loadHistoryOverview();
  }

  // =========================================================
  // RENDERIZAÇÃO DA ÁREA DE TRABALHO (HOJE OU DETALHE HISTÓRICO)
  // =========================================================

  function renderWorkspace() {
    const utils = CieloApp.utils;
    const inHistory = isViewingHistoryDetail();
    const day = getActiveWorkspaceData();
    if (!day) return;

    const headers = day.headers || [];
    const rows = day.rows || [];
    const displayIsoDate = inHistory ? day.date : day.cielo_date || day.date;
    const dateBR = utils.formatDateBR(displayIsoDate);

    if (todayData && (todayData.cielo_date || todayData.date)) {
      const topDate = utils.formatDateBR(todayData.cielo_date || todayData.date);
      els.dayBadgeLabel.textContent = todayData.cielo_date
        ? `Vendas Cielo de ${topDate}`
        : `Vendas do dia ${topDate}`;
    }

    if (inHistory) {
      els.historyDetailTitle.textContent = `Histórico — Vendas Cielo de ${dateBR}`;
      els.btnImportLabel.textContent = "Atualizar / Mesclar Planilha (.xlsx)";
    } else {
      els.btnImportLabel.textContent =
        rows.length > 0
          ? "Atualizar / Mesclar Planilha (.xlsx)"
          : "Importar Planilha (.xlsx / .xls)";
    }

    let totalBruto = 0;
    let totalLancado = 0;
    let totalPendente = 0;
    let doneCount = 0;
    let pendingCount = 0;
    let fatCount = 0;
    let recCount = 0;

    rows.forEach((row) => {
      const v = utils.parseValorBR(row.valor_bruto);
      const safeV = Number.isFinite(v) ? v : 0;
      totalBruto += safeV;
      if (row.status === "lancado") {
        doneCount++;
        totalLancado += safeV;
        if (row.turno === "Faturamento") fatCount++;
        else if (row.turno === "Recepção") recCount++;
      } else {
        pendingCount++;
        totalPendente += safeV;
      }
    });

    const totalCount = rows.length;
    const pct = totalCount > 0 ? Math.round((doneCount / totalCount) * 100) : 0;

    els.kpiTotalCount.textContent = `${totalCount} venda${totalCount === 1 ? "" : "s"}`;
    els.kpiTotalValue.textContent = utils.formatBRL(totalBruto);
    els.kpiDayInfo.textContent =
      inHistory || day.cielo_date ? `Data Cielo: ${dateBR}` : `Dia ${dateBR}`;
    els.kpiIgnoredInfo.textContent =
      day.ignored_count > 0
        ? `${day.ignored_count} res/PAY filtrada${day.ignored_count === 1 ? "" : "s"}`
        : "";

    els.kpiDoneCount.textContent = `${doneCount} / ${totalCount} (${pct}%)`;
    els.kpiDoneValue.textContent = utils.formatBRL(totalLancado);
    els.kpiProgressBar.style.width = `${pct}%`;
    els.kpiShiftSplit.innerHTML =
      `<span>Faturamento: <strong>${fatCount}</strong></span>` +
      `<span>Recepção: <strong>${recCount}</strong></span>`;

    els.kpiPendingCount.textContent = `${pendingCount} pendente${pendingCount === 1 ? "" : "s"}`;
    els.kpiPendingValue.textContent = utils.formatBRL(totalPendente);

    els.cntAll.textContent = String(totalCount);
    els.cntPending.textContent = String(pendingCount);
    els.cntDone.textContent = String(doneCount);
    document.querySelectorAll(".filter-btn").forEach((btn) => {
      btn.classList.toggle("active", btn.dataset.filter === currentFilter);
    });

    if (totalCount === 0) {
      els.emptyState.classList.remove("hidden");
      els.tableWrap.classList.add("hidden");
      els.importLogBar.classList.add("hidden");
      els.visibleRowsNote.textContent = "0 registros";
      return;
    }

    els.emptyState.classList.add("hidden");
    els.tableWrap.classList.remove("hidden");

    const idxValor = getValorBrutoColIdx(headers);
    const idxTid = getTidColIdx(headers);

    let headHtml = '<tr><th class="chk-col" title="Marcar como lançado">✓</th>';
    headers.forEach((h, colIdx) => {
      const cls = colIdx === idxValor ? ' class="cell-num"' : "";
      headHtml += `<th${cls}>${utils.escapeHtml(h)}</th>`;
    });
    headHtml += "<th>Conferência</th></tr>";
    els.tableHead.innerHTML = headHtml;

    const q = searchQuery.trim().toLowerCase();
    const visibleRows = rows.filter((row) => {
      if (currentFilter === "pending" && row.status !== "pendente") return false;
      if (currentFilter === "done" && row.status !== "lancado") return false;
      if (!q) return true;

      const cellText = (row.cells || []).map((c) => String(c ?? "")).join(" ");
      const hay = `${cellText} ${row.tid || ""} ${row.turno || ""} ${row.lancado_por || ""} ${row.status || ""}`.toLowerCase();
      return hay.includes(q);
    });

    els.visibleRowsNote.textContent = `Exibindo ${visibleRows.length} de ${totalCount} registros`;

    if (visibleRows.length === 0) {
      els.tableBody.innerHTML = `<tr><td colspan="${headers.length + 2}" class="no-match-cell">Nenhuma venda encontrada para o filtro/busca atual.</td></tr>`;
    } else {
      const parts = [];
      const isReadOnlyMode = Boolean(shiftContext.enabled) && !shiftContext.can_write;

      visibleRows.forEach((row) => {
        const isDone = row.status === "lancado";
        const isLockedByOtherShift =
          Boolean(shiftContext.enabled) &&
          isDone &&
          Boolean(row.turno) &&
          row.turno !== currentShift &&
          !shiftContext.can_override_locks;

        const isNewlyAdded =
          !inHistory &&
          !isDone &&
          latestImportId !== null &&
          row.import_id === latestImportId &&
          (day.imports || []).length > 1;

        let tr = `<tr data-tid="${utils.escapeHtml(row.tid)}" class="${isDone ? "done" : ""}">`;
        if (isReadOnlyMode) {
          tr += `<td class="chk-col"><button type="button" class="chk-btn locked" data-readonly-lock="1" aria-label="Modo somente leitura" title="Estação em modo somente leitura">${isDone ? "✓" : "🔒"}</button></td>`;
        } else if (isLockedByOtherShift) {
          const ownerLabel = row.lancado_por || row.turno;
          tr += `<td class="chk-col"><button type="button" class="chk-btn locked" data-locked-owner="${utils.escapeHtml(row.turno)}" aria-label="Bloqueado pelo turno ${utils.escapeHtml(row.turno)}" title="Lançado por ${utils.escapeHtml(ownerLabel)} (${utils.escapeHtml(row.turno)}) — somente ${utils.escapeHtml(row.turno)}, Supervisor ou Admin podem alterar">🔒</button></td>`;
        } else {
          tr += `<td class="chk-col"><button type="button" class="chk-btn ${isDone ? "checked" : ""}" aria-label="${isDone ? "Desmarcar lançamento" : "Marcar como lançado"}" title="${isDone ? "Desmarcar lançamento" : "Marcar como lançado (" + utils.escapeHtml(currentShift) + ")"}">${isDone ? "✓" : ""}</button></td>`;
        }

        headers.forEach((_, colIdx) => {
          const rawVal = row.cells && colIdx < row.cells.length ? row.cells[colIdx] : "";
          let displayVal = String(rawVal ?? "");
          let copyVal = displayVal;
          let extraCls = "";

          if (colIdx === idxValor) {
            const num = utils.parseValorBR(rawVal);
            if (Number.isFinite(num)) {
              displayVal = utils.formatValorCell(num);
              copyVal = utils.formatValorCopy(num);
            }
            extraCls = " cell-num";
          } else if (colIdx === idxTid) {
            extraCls = " cell-mono";
          }

          tr += `<td class="data-cell${extraCls}" data-copy="${utils.escapeHtml(copyVal)}" title="Clique para copiar">${utils.escapeHtml(displayVal)}</td>`;
        });

        let badgeHtml = "";
        if (isDone) {
          const timeStr = row.lancado_em ? utils.formatTimeShort(row.lancado_em) : "";
          const whoLabel = row.lancado_por || row.turno || "Lançado";
          const titleInfo = row.lancado_por && row.turno
            ? ` title="Turno: ${utils.escapeHtml(row.turno)} · Estação: ${utils.escapeHtml(row.lancado_por)}"`
            : "";
          badgeHtml = `<span class="status-badge badge-done"${titleInfo}>${utils.escapeHtml(whoLabel)}${timeStr ? ` <span class="badge-time">${utils.escapeHtml(timeStr)}</span>` : ""}</span>`;
        } else if (isNewlyAdded) {
          badgeHtml = '<span class="status-badge badge-new">Pendente · Novo</span>';
        } else {
          badgeHtml = '<span class="status-badge badge-pending">Pendente</span>';
        }

        tr += `<td>${badgeHtml}</td></tr>`;
        parts.push(tr);
      });
      els.tableBody.innerHTML = parts.join("");
    }

    if (inHistory) {
      const updated = day.updated_at ? utils.formatDateTimeBR(day.updated_at) : "-";
      const archived = day.archived_at ? utils.formatDateTimeBR(day.archived_at) : "-";
      els.importLogBar.innerHTML =
        `<span>Arquivado em: <strong>${utils.escapeHtml(archived)}</strong></span>` +
        `<span>Última atualização: <strong>${utils.escapeHtml(updated)}</strong></span>`;
      els.importLogBar.classList.remove("hidden");
    } else {
      const imports = day.imports || [];
      if (imports.length > 0) {
        const last = imports[imports.length - 1];
        els.importLogBar.innerHTML =
          `<span>Última importação: <strong>${utils.escapeHtml(last.filename)}</strong> (${utils.escapeHtml(last.shift)} · ${utils.escapeHtml(utils.formatDateTimeBR(last.at))})</span>` +
          `<span>Importações hoje: <strong>${imports.length}</strong></span>`;
        els.importLogBar.classList.remove("hidden");
      } else {
        els.importLogBar.classList.add("hidden");
      }
    }
  }

  // =========================================================
  // RENDERIZAÇÃO DO HISTÓRICO (DATAS + BUSCA GLOBAL)
  // =========================================================

  function renderHistoryDaysGrid() {
    const utils = CieloApp.utils;
    els.historyCountBadge.textContent = String(historyDaysList.length);

    if (historyDaysList.length === 0) {
      els.historyEmptyState.classList.remove("hidden");
      els.historyMonthBar.classList.add("hidden");
      els.historyDaysGrid.innerHTML = "";
      return;
    }

    els.historyEmptyState.classList.add("hidden");

    const monthCounts = new Map();
    historyDaysList.forEach((d) => {
      const ym = String(d.date || "").slice(0, 7);
      if (ym.length === 7) {
        monthCounts.set(ym, (monthCounts.get(ym) || 0) + 1);
      }
    });
    const months = Array.from(monthCounts.keys()).sort((a, b) => b.localeCompare(a));

    let activeMonth = selectedHistoryMonth;
    if (activeMonth === "auto") {
      activeMonth = months.length > 1 ? months[0] : "all";
    } else if (activeMonth !== "all" && !monthCounts.has(activeMonth)) {
      activeMonth = months.length > 1 ? months[0] : "all";
      selectedHistoryMonth = "auto";
    }

    const totalDays = historyDaysList.length;
    const optionParts = [
      `<option value="all">Todos os meses (${totalDays} ${totalDays === 1 ? "dia" : "dias"})</option>`,
    ];
    months.forEach((ym) => {
      const cnt = monthCounts.get(ym) || 0;
      optionParts.push(
        `<option value="${utils.escapeHtml(ym)}">${utils.escapeHtml(utils.formatMonthBR(ym))} (${cnt} ${cnt === 1 ? "dia" : "dias"})</option>`
      );
    });
    els.histMonthFilter.innerHTML = optionParts.join("");
    els.histMonthFilter.value = activeMonth;

    const visibleDays =
      activeMonth === "all"
        ? historyDaysList
        : historyDaysList.filter((d) => String(d.date || "").slice(0, 7) === activeMonth);

    els.historyMonthBar.classList.remove("hidden");
    els.historyMonthSummary.textContent =
      activeMonth === "all"
        ? `${totalDays} data(s) arquivada(s) no histórico`
        : `Exibindo ${visibleDays.length} de ${totalDays} data(s) (${utils.formatMonthBR(activeMonth)})`;

    els.historyDaysGrid.innerHTML = visibleDays
      .map((d) => {
        const hasPending = d.pending_count > 0;
        const badgeHtml = hasPending
          ? `<span class="status-badge badge-pending">⚠ ${d.pending_count} pendente${d.pending_count === 1 ? "" : "s"}</span>`
          : `<span class="status-badge badge-done">✓ Concluído</span>`;

        return `
          <article class="card history-day-card ${hasPending ? "has-pending" : "all-done"}" data-open-history-date="${utils.escapeHtml(d.date)}">
            <div class="history-day-head">
              <span class="history-day-date tabular-nums">📅 ${utils.escapeHtml(utils.formatDateBR(d.date))}</span>
              ${badgeHtml}
            </div>
            <div class="history-day-totals">
              <div>
                <div class="muted-text">Valor Bruto</div>
                <div class="history-day-bruto tabular-nums">${utils.escapeHtml(utils.formatBRL(d.total_bruto))}</div>
              </div>
              <div style="text-align:right">
                <div class="muted-text">Lançado</div>
                <div class="tabular-nums" style="font-weight:700;color:var(--success)">${utils.escapeHtml(utils.formatBRL(d.total_lancado))}</div>
              </div>
            </div>
            <div class="history-day-meta tabular-nums">
              <span>${d.done_count}/${d.total_count} lançadas</span>
              <span>Fat: ${d.faturamento_count} · Rec: ${d.recepcao_count}</span>
            </div>
          </article>
        `;
      })
      .join("");
  }

  async function runGlobalHistorySearch() {
    const utils = CieloApp.utils;
    const q = els.histGlobalSearch.value.trim();
    const status = els.histGlobalStatus.value;
    const shift = els.histGlobalShift.value;

    const isSearching = Boolean(q) || status !== "all" || shift !== "all";
    if (!isSearching) {
      els.histSearchResultsCard.classList.add("hidden");
      return;
    }

    try {
      const res = await store.searchHistory({ q, status, shift });
      els.histSearchResultsCard.classList.remove("hidden");
      els.histSearchSummary.innerHTML =
        `<strong>${res.total_matched}</strong> venda(s) encontrada(s) · Total: <strong>${utils.escapeHtml(utils.formatBRL(res.total_valor))}</strong> (${res.done_count} lançadas · ${res.pending_count} pendentes)` +
        (res.truncated ? " · exibindo os 200 primeiros" : "");

      if (!res.results || res.results.length === 0) {
        els.histSearchBody.innerHTML =
          '<tr><td colspan="9" class="no-match-cell">Nenhuma venda encontrada no histórico para esses critérios.</td></tr>';
        return;
      }

      els.histSearchBody.innerHTML = res.results
        .map((r) => {
          const isDone = r.status === "lancado";
          const headers = r.headers || [];
          const findCell = (candidates) => {
            for (let i = 0; i < headers.length; i++) {
              const nh = String(headers[i] || "").trim().toUpperCase();
              if (candidates.includes(nh)) return r.cells[i] ?? "";
            }
            return "";
          };

          const hora = findCell(["HORA DA VENDA", "HORA"]);
          const forma = findCell(["FORMA DE PAGAMENTO"]);
          const parc = findCell(["QUANTIDADE TOTAL DE PARCELAS", "PARCELAS"]);
          const bandeira = findCell(["BANDEIRA"]);
          const valorDisplay = utils.formatValorCell(r.valor_bruto);
          const valorCopy = utils.formatValorCopy(r.valor_bruto);
          const dateBR = utils.formatDateBR(r.sale_date);

          const whoLabel = r.lancado_por || r.turno || "Lançado";
          const badge = isDone
            ? `<span class="status-badge badge-done" title="Turno: ${utils.escapeHtml(r.turno || "")}">${utils.escapeHtml(whoLabel)}${r.lancado_em ? ` <span class="badge-time">${utils.escapeHtml(utils.formatTimeShort(r.lancado_em))}</span>` : ""}</span>`
            : '<span class="status-badge badge-pending">Pendente</span>';

          return `
            <tr class="${isDone ? "done" : ""}">
              <td class="data-cell tabular-nums" data-copy="${utils.escapeHtml(dateBR)}" title="Clique para copiar">${utils.escapeHtml(dateBR)}</td>
              <td class="data-cell tabular-nums" data-copy="${utils.escapeHtml(hora)}" title="Clique para copiar">${utils.escapeHtml(hora)}</td>
              <td class="data-cell" data-copy="${utils.escapeHtml(forma)}" title="Clique para copiar">${utils.escapeHtml(forma)}</td>
              <td class="data-cell tabular-nums" data-copy="${utils.escapeHtml(parc)}" title="Clique para copiar">${utils.escapeHtml(parc)}</td>
              <td class="data-cell" data-copy="${utils.escapeHtml(bandeira)}" title="Clique para copiar">${utils.escapeHtml(bandeira)}</td>
              <td class="data-cell cell-num" data-copy="${utils.escapeHtml(valorCopy)}" title="Clique para copiar">${utils.escapeHtml(valorDisplay)}</td>
              <td class="data-cell cell-mono" data-copy="${utils.escapeHtml(r.tid)}" title="Clique para copiar">${utils.escapeHtml(r.tid)}</td>
              <td>${badge}</td>
              <td><button type="button" class="btn btn-secondary btn-sm" data-open-history-date="${utils.escapeHtml(r.sale_date)}">Abrir dia →</button></td>
            </tr>
          `;
        })
        .join("");
    } catch (err) {
      showToast(err.message || "Erro ao pesquisar no histórico.", "error");
    }
  }

  function showMergeSummary(summary) {
    const utils = CieloApp.utils;
    els.mergeFileMeta.textContent = `${summary.filename} · Turno: ${summary.shift} · ${utils.formatDateTimeBR(summary.at)}`;

    const items = [];
    const routed = Array.isArray(summary.routed_to_history) ? summary.routed_to_history : [];

    if (summary.archived_previous_date) {
      const prevBR = utils.formatDateBR(summary.archived_previous_date);
      items.push(
        `<span class="stat-preserved">📦 Dia anterior (<strong>${utils.escapeHtml(prevBR)}</strong>) salvo automaticamente no Histórico <button type="button" class="btn btn-secondary btn-sm" style="margin-left:6px" data-open-history-date="${utils.escapeHtml(summary.archived_previous_date)}">Ver ${utils.escapeHtml(prevBR)} →</button></span>`
      );
    }

    if (routed.length > 0) {
      routed.forEach((r) => {
        const rBR = utils.formatDateBR(r.date);
        items.push(
          `<span class="stat-added">📚 Data anterior (<strong>${utils.escapeHtml(rBR)}</strong>) enviada direto para o Histórico (+${r.added} novo(s) · ${r.preserved_total} preservado(s)) <button type="button" class="btn btn-secondary btn-sm" style="margin-left:6px" data-open-history-date="${utils.escapeHtml(r.date)}">Abrir ${utils.escapeHtml(rBR)} →</button></span>`
        );
      });
    }

    if (routed.length === 0 || summary.added > 0 || summary.preserved_total > 0) {
      if (routed.length === 0) {
        items.push(
          `<span class="stat-added">+${summary.added} novo(s) TID(s) adicionado(s) como Pendente</span>`,
          `<span class="stat-preserved"><strong>${summary.preserved_total}</strong> TID(s) preservado(s) intacto(s) (${summary.preserved_done} Lançado · ${summary.preserved_pending} Pendente)</span>`
        );
      }
    }

    if (summary.ignored_count > 0) {
      items.push(
        `<span class="stat-ignored">${summary.ignored_count} linha(s) res/PAY ignorada(s)</span>`
      );
    }
    if (summary.duplicates_in_file > 0) {
      items.push(
        `<span class="stat-ignored">${summary.duplicates_in_file} TID(s) repetido(s) no arquivo ignorado(s)</span>`
      );
    }

    els.mergeStats.innerHTML = items.join("");
    els.mergeBanner.classList.remove("hidden");
  }

  // =========================================================
  // CARREGAMENTO E SINCRONIZAÇÃO
  // =========================================================

  async function refreshHistoryCount() {
    try {
      historyDaysList = await store.listHistoryDays();
      els.historyCountBadge.textContent = String(historyDaysList.length);
    } catch (_) {
      // mantém contador atual
    }
  }

  async function loadHistoryOverview() {
    try {
      historyDaysList = await store.listHistoryDays();
      renderHistoryDaysGrid();
      await runGlobalHistorySearch();
      if (store.mode === "api") setSyncStatus("online", "Online · Sincronizado");
      else setSyncStatus("offline", "Modo Local (Navegador)");
    } catch (err) {
      setSyncStatus("error", "Sem conexão com servidor");
      showToast(err.message || "Falha ao carregar histórico.", "error");
    }
  }

  async function loadHistoryDetail(saleDate, options) {
    const opts = options || {};
    const silent = Boolean(opts.silent);
    const sinceVersion =
      opts.useSinceVersion && historyDayData && historyDayData.date === saleDate
        ? historyDayData.version
        : null;

    if (isSyncing && silent) return;
    isSyncing = true;
    try {
      const res = await store.getHistoryDay(saleDate, sinceVersion);
      if (store.mode === "api") setSyncStatus("online", "Online · Sincronizado");
      else setSyncStatus("offline", "Modo Local (Navegador)");

      if (res.changed) {
        historyDayData = res.day;
        renderWorkspace();
      }
    } catch (err) {
      setSyncStatus("error", "Sem conexão com servidor");
      if (!silent) showToast(err.message || "Falha ao carregar data do histórico.", "error");
    } finally {
      isSyncing = false;
    }
  }

  async function loadToday(options) {
    const opts = options || {};
    const silent = Boolean(opts.silent);
    const sinceVersion = opts.useSinceVersion && todayData ? todayData.version : null;
    const sinceDay = opts.useSinceVersion && todayData ? todayData.date : null;

    if (isSyncing && silent) return;
    isSyncing = true;

    try {
      const res = await store.getToday(sinceVersion, sinceDay);
      if (store.mode === "api") {
        setSyncStatus("online", "Online · Sincronizado");
      } else {
        setSyncStatus("offline", "Modo Local (Navegador)");
      }

      if (res.changed) {
        const prevDate = todayData ? todayData.date : null;
        todayData = res.day || CieloApp.store.createEmptyDay(res.date);
        if (prevDate && prevDate !== todayData.date) {
          latestImportId = null;
          els.mergeBanner.classList.add("hidden");
          await refreshHistoryCount();
        }
        if (activeTab === "today") {
          renderWorkspace();
        }
      }
    } catch (err) {
      setSyncStatus("error", "Sem conexão com servidor");
      if (!silent) {
        showToast(err.message || "Falha ao carregar dados.", "error");
      }
    } finally {
      isSyncing = false;
    }
  }

  async function handleFileImport(file) {
    if (!file) return;
    els.btnImport.disabled = true;
    try {
      const buffer = await file.arrayBuffer();
      const parsed = CieloApp.excel.parseCieloWorkbook(buffer);

      if (parsed.rows.length === 0) {
        showToast(
          `Nenhuma venda válida encontrada (${parsed.ignoredCount} linhas res/PAY filtradas).`,
          "error"
        );
        return;
      }

      const payload = {
        filename: file.name,
        shift: currentShift,
        headers: parsed.headers,
        rows: parsed.rows,
        ignored_count: parsed.ignoredCount,
      };

      let result;
      if (isViewingHistoryDetail()) {
        result = await store.importHistoryRows(selectedHistoryDate, payload);
        historyDayData = result.day;
        await refreshHistoryCount();
      } else {
        result = await store.importRows(payload);
        todayData = result.day;
        const imports = todayData.imports || [];
        latestImportId = imports.length > 0 ? imports[imports.length - 1].id : null;
        await refreshHistoryCount();
      }

      renderWorkspace();
      showMergeSummary(result.summary);

      const routed = Array.isArray(result.summary.routed_to_history)
        ? result.summary.routed_to_history
        : [];
      if (routed.length > 0 && (!todayData || todayData.cielo_date !== routed[0].date)) {
        const dBR = CieloApp.utils.formatDateBR(routed[0].date);
        showToast(`Data ${dBR} enviada direto para o Histórico!`, "success");
      } else if (result.summary.archived_previous_date) {
        const prevBR = CieloApp.utils.formatDateBR(result.summary.archived_previous_date);
        showToast(`Dia ${prevBR} arquivado no Histórico e novo dia carregado!`, "success");
      } else if (result.summary.added > 0) {
        showToast(`+${result.summary.added} venda(s) adicionada(s)!`, "success");
      } else {
        showToast("Planilha conferida: nenhum TID novo — lançamentos preservados.", "success");
      }
    } catch (err) {
      showToast(err.message || "Erro ao importar planilha.", "error");
    } finally {
      els.btnImport.disabled = false;
      els.fileInput.value = "";
    }
  }

  async function handleToggleRow(tid) {
    const inHistory = isViewingHistoryDetail();
    const targetData = getActiveWorkspaceData();
    if (!targetData) return;

    const row = (targetData.rows || []).find(
      (r) => String(r.tid).trim() === String(tid).trim()
    );
    if (!row) return;

    const nextStatus = row.status === "lancado" ? "pendente" : "lancado";
    const prevSnapshot = {
      status: row.status,
      turno: row.turno,
      lancado_por: row.lancado_por,
      lancado_em: row.lancado_em,
    };

    const stationLabel =
      shiftContext.station &&
      shiftContext.station.label &&
      shiftContext.station.shift === currentShift
        ? shiftContext.station.label
        : null;

    row.status = nextStatus;
    row.turno = nextStatus === "lancado" ? currentShift : null;
    row.lancado_por = nextStatus === "lancado" ? stationLabel : null;
    row.lancado_em = nextStatus === "lancado" ? CieloApp.utils.nowISOLocal() : null;
    renderWorkspace();

    try {
      const res = inHistory
        ? await store.toggleHistoryItem(selectedHistoryDate, tid, nextStatus, currentShift)
        : await store.toggleItem(tid, nextStatus, currentShift);

      if (res.item) {
        row.status = res.item.status;
        row.turno = res.item.turno;
        row.lancado_por = res.item.lancado_por;
        row.lancado_em = res.item.lancado_em;
      }
      if (typeof res.version === "number") {
        targetData.version = res.version;
      }
      if (res.updated_at) {
        targetData.updated_at = res.updated_at;
      }
      renderWorkspace();
      if (inHistory) refreshHistoryCount();
    } catch (err) {
      row.status = prevSnapshot.status;
      row.turno = prevSnapshot.turno;
      row.lancado_por = prevSnapshot.lancado_por;
      row.lancado_em = prevSnapshot.lancado_em;
      renderWorkspace();
      showToast(err.message || "Erro ao salvar marcação.", "error");
    }
  }

  function prepareAndPrint() {
    const utils = CieloApp.utils;
    const day = getActiveWorkspaceData();
    if (!day || !day.rows || day.rows.length === 0) {
      showToast("Importe uma planilha antes de imprimir.", "error");
      return;
    }

    const doneRows = day.rows.filter((r) => r.status === "lancado");
    if (doneRows.length === 0) {
      alert(
        "Nenhuma linha marcada como lançada ainda. Clique na caixinha à esquerda das linhas já conferidas antes de imprimir."
      );
      return;
    }

    const headers = day.headers || [];
    const idxValor = getValorBrutoColIdx(headers);
    const totalDone = doneRows.reduce((acc, r) => {
      const v = utils.parseValorBR(r.valor_bruto);
      return acc + (Number.isFinite(v) ? v : 0);
    }, 0);

    const dateTag = day.date ? `Data ${utils.formatDateBR(day.date)} · ` : "";
    els.printMeta.textContent =
      `${dateTag}Gerado em ${new Date().toLocaleString("pt-BR")} — ${doneRows.length} lançamento(s)`;
    els.printTotal.textContent = utils.formatBRL(totalDone);

    let headHtml = "<tr>";
    headers.forEach((h, i) => {
      const align = i === idxValor ? ' style="text-align:right"' : "";
      headHtml += `<th${align}>${utils.escapeHtml(h)}</th>`;
    });
    headHtml += "<th>TURNO</th></tr>";
    els.printTableHead.innerHTML = headHtml;

    const bodyParts = doneRows.map((row, idx) => {
      const zebra = idx % 2 === 0 ? "print-row-a" : "print-row-b";
      let tr = `<tr class="${zebra}">`;
      headers.forEach((_, colIdx) => {
        const rawVal = row.cells && colIdx < row.cells.length ? row.cells[colIdx] : "";
        let displayVal = String(rawVal ?? "");
        let style = "";
        if (colIdx === idxValor) {
          const num = utils.parseValorBR(rawVal);
          if (Number.isFinite(num)) {
            displayVal = utils.formatValorCell(num);
          }
          style = ' style="text-align:right;font-weight:700"';
        }
        tr += `<td${style}>${utils.escapeHtml(displayVal)}</td>`;
      });
      const timeStr = row.lancado_em ? ` (${utils.formatTimeShort(row.lancado_em)})` : "";
      const whoPrint = row.lancado_por || row.turno || "";
      tr += `<td>${utils.escapeHtml(whoPrint + timeStr)}</td></tr>`;
      return tr;
    });

    els.printTableBody.innerHTML = bodyParts.join("");
    global.print();
  }

  function startSyncLoop() {
    if (pollTimer) clearInterval(pollTimer);
    if (store.mode === "api") {
      pollTimer = setInterval(() => {
        if (document.hidden) return;
        if (activeTab === "today") {
          loadToday({ silent: true, useSinceVersion: true });
        } else if (isViewingHistoryDetail()) {
          loadHistoryDetail(selectedHistoryDate, { silent: true, useSinceVersion: true });
        }
      }, POLL_INTERVAL_MS);

      document.addEventListener("visibilitychange", () => {
        if (document.hidden) return;
        if (activeTab === "today") {
          loadToday({ silent: true, useSinceVersion: true });
        } else if (isViewingHistoryDetail()) {
          loadHistoryDetail(selectedHistoryDate, { silent: true, useSinceVersion: true });
        } else {
          loadHistoryOverview();
        }
      });
    } else {
      global.addEventListener("storage", (ev) => {
        if (ev.key === CieloApp.store.LOCAL_STORAGE_KEY || ev.key === CieloApp.store.LOCAL_HISTORY_KEY) {
          if (activeTab === "today") loadToday({ silent: true, useSinceVersion: false });
          else if (isViewingHistoryDetail()) loadHistoryDetail(selectedHistoryDate, { silent: true, useSinceVersion: false });
          else loadHistoryOverview();
        }
      });
    }
  }

  async function handleCellCopy(cell) {
    const textToCopy = cell.getAttribute("data-copy") ?? cell.textContent;
    cell.classList.remove("copy-flash");
    void cell.offsetWidth;
    cell.classList.add("copy-flash");
    const ok = await CieloApp.utils.copyText(textToCopy);
    if (ok) {
      showToast(`Copiado: ${textToCopy}`, "success");
    } else {
      showToast("Não foi possível copiar automaticamente.", "error");
    }
  }

  function isFileDragEvent(ev) {
    const dt = ev.dataTransfer;
    if (!dt || !dt.types) return false;
    return Array.from(dt.types).includes("Files");
  }

  function showDropOverlay() {
    if (shiftContext.enabled && (!shiftContext.authorized || !shiftContext.can_write)) {
      return;
    }
    if (isViewingHistoryDetail()) {
      const dateBR = CieloApp.utils.formatDateBR(selectedHistoryDate);
      els.dropOverlaySub.textContent = `Será mesclada no histórico de ${dateBR} (.xlsx ou .xls)`;
    } else if (activeTab === "history") {
      els.dropOverlaySub.textContent = "Abra 'Conferência do Dia' ou uma data do Histórico para importar";
    } else {
      els.dropOverlaySub.textContent = "Arquivos .xlsx ou .xls — mesclagem automática por TID";
    }
    els.dropOverlay.classList.remove("hidden");
  }

  function hideDropOverlay() {
    dragDepth = 0;
    els.dropOverlay.classList.add("hidden");
  }

  function bindDragAndDrop() {
    global.addEventListener("dragenter", (ev) => {
      if (!isFileDragEvent(ev)) return;
      ev.preventDefault();
      if (shiftContext.enabled && (!shiftContext.authorized || !shiftContext.can_write)) return;
      dragDepth++;
      showDropOverlay();
    });

    global.addEventListener("dragover", (ev) => {
      if (!isFileDragEvent(ev)) return;
      ev.preventDefault();
      if (ev.dataTransfer) {
        ev.dataTransfer.dropEffect =
          shiftContext.enabled && (!shiftContext.authorized || !shiftContext.can_write)
            ? "none"
            : "copy";
      }
    });

    global.addEventListener("dragleave", (ev) => {
      if (!isFileDragEvent(ev)) return;
      ev.preventDefault();
      dragDepth = Math.max(0, dragDepth - 1);
      if (dragDepth === 0) {
        hideDropOverlay();
      }
    });

    global.addEventListener("drop", (ev) => {
      if (!isFileDragEvent(ev)) return;
      ev.preventDefault();
      hideDropOverlay();

      if (shiftContext.enabled && !shiftContext.authorized) return;
      if (shiftContext.enabled && !shiftContext.can_write) {
        showToast("Estação em modo somente leitura.", "error");
        return;
      }

      if (activeTab === "history" && !selectedHistoryDate) {
        showToast("Abra 'Conferência do Dia' ou uma data do Histórico para soltar a planilha.", "error");
        return;
      }

      const files = ev.dataTransfer && ev.dataTransfer.files;
      if (!files || files.length === 0) return;

      const file = files[0];
      const lowerName = String(file.name || "").toLowerCase();
      if (!lowerName.endsWith(".xlsx") && !lowerName.endsWith(".xls")) {
        showToast("Formato inválido. Solte uma planilha .xlsx ou .xls da Cielo.", "error");
        return;
      }

      handleFileImport(file);
    });
  }

  function bindEvents() {
    // ---- Eventos da Tela de Bloqueio (Estação não cadastrada) ----
    els.gatePinForm.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const pin = els.gatePinInput.value.trim();
      if (!pin) return;
      els.btnGatePin.disabled = true;
      els.gateErrorMsg.classList.add("hidden");
      try {
        const res = await store.unlockShift(pin);
        els.gatePinInput.value = "";
        shiftContext = res.context;
        if (res.matched === "admin") {
          els.gateAuthorizedNote.textContent =
            "PIN Admin confirmado. Cadastre este PC abaixo ou entre temporariamente:";
          els.gateRegisterForm.classList.remove("hidden");
          els.btnGateTempAdmin.classList.remove("hidden");
        } else if (res.matched === "supervisor") {
          els.gateAuthorizedNote.textContent =
            "PIN Supervisor confirmado. Escolha o perfil para cadastrar este computador:";
          els.gateRegisterForm.classList.remove("hidden");
          els.btnGateTempAdmin.classList.add("hidden");
        }
      } catch (err) {
        els.gateErrorMsg.textContent = err.message || "PIN incorreto.";
        els.gateErrorMsg.classList.remove("hidden");
        els.gatePinInput.select();
      } finally {
        els.btnGatePin.disabled = false;
      }
    });

    els.gateRegisterForm.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const shift = els.gateShiftSelect.value;
      const label = els.gateLabelInput.value.trim();
      els.btnGateRegister.disabled = true;
      try {
        const res = await store.saveStation({
          ip: shiftContext.client_ip,
          shift,
          label,
        });
        const lockRes = await store.lockShift();
        applyShiftContext(lockRes.context || res.context);
        await enterAuthorizedApp();
        showToast(`Computador cadastrado como ${shift}!`, "success");
      } catch (err) {
        els.gateErrorMsg.textContent = err.message || "Erro ao cadastrar estação.";
        els.gateErrorMsg.classList.remove("hidden");
      } finally {
        els.btnGateRegister.disabled = false;
      }
    });

    els.btnGateTempAdmin.addEventListener("click", async () => {
      applyShiftContext(shiftContext);
      await enterAuthorizedApp();
      showToast("Modo Admin temporário ativo!", "success");
    });

    document.querySelectorAll(".shift-btn").forEach((btn) => {
      btn.addEventListener("click", () => {
        const targetShift = btn.dataset.shift;
        if (targetShift === currentShift) return;
        if (shiftContext.enabled && !shiftContext.can_switch_freely) {
          openAccessModal();
          return;
        }
        setShift(targetShift, true);
        renderWorkspace();
      });
    });

    els.btnSmartAccess.addEventListener("click", openAccessModal);
    els.btnCloseAccess.addEventListener("click", closeAccessModal);
    els.accessModal.addEventListener("click", (ev) => {
      if (ev.target === els.accessModal) closeAccessModal();
    });

    const handleLockToDefault = async () => {
      try {
        const res = await store.lockShift();
        applyShiftContext(res.context);
        closeAccessModal();
        showToast(`Travado no turno padrão (${currentShift})`, "success");
      } catch (err) {
        showToast(err.message || "Erro ao travar turno.", "error");
      }
    };
    els.btnLockShift.addEventListener("click", handleLockToDefault);
    els.btnModalLock.addEventListener("click", handleLockToDefault);

    els.pinUnlockForm.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const pin = els.pinInput.value.trim();
      if (!pin) return;
      els.btnSubmitPin.disabled = true;
      els.pinErrorMsg.classList.add("hidden");
      try {
        const res = await store.unlockShift(pin);
        applyShiftContext(res.context);
        els.pinInput.value = "";
        if (res.matched === "admin" || res.matched === "supervisor") {
          await openAccessModal();
          showToast(
            res.matched === "admin"
              ? "Modo Livre (Admin) ativado!"
              : "Modo Supervisor ativado!",
            "success"
          );
        } else {
          closeAccessModal();
          showToast(`Turno alterado para ${currentShift}`, "success");
        }
      } catch (err) {
        els.pinErrorMsg.textContent = err.message || "PIN incorreto.";
        els.pinErrorMsg.classList.remove("hidden");
        els.pinInput.select();
      } finally {
        els.btnSubmitPin.disabled = false;
      }
    });

    els.stationForm.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const ip = els.stationIpInput.value.trim();
      const shift = els.stationShiftSelect.value;
      const label = els.stationLabelInput.value.trim();
      if (!ip) return;
      els.btnSaveStation.disabled = true;
      try {
        const res = await store.saveStation({ ip, shift, label });
        if (res.context) applyShiftContext(res.context);
        await loadStationsInModal();
        showToast(`Estação ${ip} salva como ${shift}!`, "success");
      } catch (err) {
        showToast(err.message || "Erro ao salvar estação.", "error");
      } finally {
        els.btnSaveStation.disabled = false;
      }
    });

    els.stationsList.addEventListener("click", async (ev) => {
      const delBtn = ev.target.closest("[data-delete-station-ip]");
      if (!delBtn) return;
      const ip = delBtn.getAttribute("data-delete-station-ip");
      if (!ip) return;
      try {
        const res = await store.deleteStation(ip);
        if (res.context) applyShiftContext(res.context);
        await loadStationsInModal();
        showToast(`Estação ${ip} removida.`);
      } catch (err) {
        showToast(err.message || "Erro ao remover estação.", "error");
      }
    });

    document.addEventListener("keydown", (ev) => {
      if (ev.key === "Escape" && !els.accessModal.classList.contains("hidden")) {
        closeAccessModal();
      }
    });

    els.btnTheme.addEventListener("click", () => {
      const next = currentTheme === "dark" ? "light" : "dark";
      applyTheme(next, true);
      showToast(`Tema ${next === "dark" ? "escuro" : "claro"} ativado`);
    });

    // Abas principais
    els.tabToday.addEventListener("click", () => switchTab("today"));
    els.tabHistory.addEventListener("click", () => switchTab("history"));
    els.btnBackToHistory.addEventListener("click", backToHistoryOverview);
    els.btnRefreshHistory.addEventListener("click", async () => {
      await loadHistoryOverview();
      showToast("Histórico atualizado", "success");
    });

    // Busca global no histórico
    els.histGlobalSearch.addEventListener("input", () => {
      clearTimeout(histSearchTimer);
      histSearchTimer = setTimeout(runGlobalHistorySearch, 180);
    });
    els.histGlobalStatus.addEventListener("change", runGlobalHistorySearch);
    els.histGlobalShift.addEventListener("change", runGlobalHistorySearch);
    els.histMonthFilter.addEventListener("change", () => {
      selectedHistoryMonth = els.histMonthFilter.value || "all";
      renderHistoryDaysGrid();
    });
    els.btnClearHistSearch.addEventListener("click", () => {
      els.histGlobalSearch.value = "";
      els.histGlobalStatus.value = "all";
      els.histGlobalShift.value = "all";
      els.histSearchResultsCard.classList.add("hidden");
    });

    // Abrir data clicando no card ou no botão da busca global
    els.historyOverviewSection.addEventListener("click", async (ev) => {
      const openEl = ev.target.closest("[data-open-history-date]");
      if (openEl) {
        const d = openEl.getAttribute("data-open-history-date");
        if (d) await openHistoryDate(d);
        return;
      }
      const cell = ev.target.closest("td.data-cell");
      if (cell) {
        await handleCellCopy(cell);
      }
    });

    // Importar planilha (funciona tanto em Hoje quanto em uma data do Histórico)
    const triggerFilePicker = () => els.fileInput.click();
    els.btnImport.addEventListener("click", triggerFilePicker);
    els.btnEmptyImport.addEventListener("click", triggerFilePicker);
    els.fileInput.addEventListener("change", (ev) => {
      const file = ev.target.files && ev.target.files[0];
      if (file) handleFileImport(file);
    });

    els.btnRefresh.addEventListener("click", async () => {
      if (isViewingHistoryDetail()) {
        await loadHistoryDetail(selectedHistoryDate, { silent: false, useSinceVersion: false });
      } else {
        await loadToday({ silent: false, useSinceVersion: false });
      }
      showToast("Dados atualizados", "success");
    });

    els.btnCloseMergeBanner.addEventListener("click", () => {
      els.mergeBanner.classList.add("hidden");
    });

    els.mergeStats.addEventListener("click", async (ev) => {
      const openBtn = ev.target.closest("[data-open-history-date]");
      if (openBtn) {
        const d = openBtn.getAttribute("data-open-history-date");
        if (d) await openHistoryDate(d);
      }
    });

    document.querySelectorAll(".filter-btn").forEach((btn) => {
      btn.addEventListener("click", () => {
        currentFilter = btn.dataset.filter;
        renderWorkspace();
      });
    });

    els.searchInput.addEventListener("input", (ev) => {
      searchQuery = ev.target.value;
      renderWorkspace();
    });

    els.tableBody.addEventListener("click", async (ev) => {
      const chkBtn = ev.target.closest(".chk-btn");
      if (chkBtn) {
        if (chkBtn.hasAttribute("data-readonly-lock")) {
          showToast("Estação em modo somente leitura.", "error");
          return;
        }
        if (chkBtn.classList.contains("locked")) {
          const owner = chkBtn.getAttribute("data-locked-owner") || "outro turno";
          showToast(
            `Lançado por ${owner}. Somente ${owner}, Supervisor ou Admin podem alterar.`,
            "error"
          );
          return;
        }
        const tr = chkBtn.closest("tr");
        if (tr && tr.dataset.tid) {
          await handleToggleRow(tr.dataset.tid);
        }
        return;
      }

      const cell = ev.target.closest("td.data-cell");
      if (cell) {
        await handleCellCopy(cell);
      }
    });

    els.btnPrint.addEventListener("click", prepareAndPrint);

    els.btnExcel.addEventListener("click", () => {
      try {
        CieloApp.excel.exportBatchToExcel(getActiveWorkspaceData());
        showToast("Planilha Excel exportada!", "success");
      } catch (err) {
        showToast(err.message || "Erro ao exportar Excel.", "error");
      }
    });

    bindDragAndDrop();
  }

  async function enterAuthorizedApp() {
    if (appDataLoaded) {
      await Promise.all([
        loadToday({ silent: false, useSinceVersion: false }),
        refreshHistoryCount(),
      ]);
      return;
    }
    appDataLoaded = true;
    await Promise.all([
      loadToday({ silent: false, useSinceVersion: false }),
      refreshHistoryCount(),
    ]);
    startSyncLoop();
  }

  async function bootstrap() {
    cacheElements();
    applyTheme(loadInitialTheme(), false);
    setShift(loadInitialShift(), false);
    updateViewVisibility();
    bindEvents();

    store = await CieloApp.store.initStore();
    await refreshShiftContext();
    if (!shiftContext.enabled || shiftContext.authorized) {
      await enterAuthorizedApp();
    } else {
      els.gatePinInput.focus();
    }
  }

  document.addEventListener("DOMContentLoaded", bootstrap);
})(window);
