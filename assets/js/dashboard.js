const dashboardStatus = document.querySelector("#dashboard-status");
const dashboardContent = document.querySelector("#dashboard-content");
const expectedRole = document.body.dataset.expectedRole;
const panelRoutes = {
  Administrador: "../admin/index.html",
  Normal: "../usuario/index.html",
};
let csrfToken = "";
let memberRecords = [];
let photoPreviewUrl = "";

const moneyFormatter = new Intl.NumberFormat("es-MX", {
  style: "currency",
  currency: "MXN",
});
const numberFormatter = new Intl.NumberFormat("es-MX");
const expandedLists = new Map();

function setStatusMessage(elementId, message, state = "") {
  const element = document.querySelector(`#${elementId}`);
  if (element) {
    element.textContent = message;
    element.dataset.state = state;
  }
}

// Limita filas visibles por contenedor y conserva el estado expandido por clave
function applyListLimit(container, limit = 8) {
  if (!container) return;
  const items = Array.from(container.children);
  const key = container.id || container.className;
  const host = container.closest(".table-scroll") || container;
  const existingWrap = host.parentElement?.querySelector(`.list-toggle-wrap[data-for="${key}"]`);

  if (items.length <= limit) {
    items.forEach((el) => el.classList.remove("is-collapsed-row"));
    if (existingWrap) existingWrap.remove();
    return;
  }

  let isExpanded = expandedLists.get(key) === true;

  const updateVisibility = () => {
    items.forEach((el, idx) => {
      el.classList.toggle("is-collapsed-row", !isExpanded && idx >= limit);
    });
    if (toggleBtn) {
      toggleBtn.textContent = isExpanded
        ? `Mostrar solo ${limit}`
        : `Ver todos (${numberFormatter.format(items.length)})`;
      toggleBtn.setAttribute("aria-expanded", String(isExpanded));
    }
  };

  let wrap = existingWrap;
  let toggleBtn = wrap?.querySelector("button");
  if (!wrap) {
    wrap = document.createElement("div");
    wrap.className = "list-toggle-wrap";
    wrap.dataset.for = key;
    toggleBtn = document.createElement("button");
    toggleBtn.type = "button";
    toggleBtn.className = "secondary-button btn-compact";
    wrap.append(toggleBtn);
    host.after(wrap);
  }

  toggleBtn.onclick = () => {
    isExpanded = !isExpanded;
    expandedLists.set(key, isExpanded);
    updateVisibility();
  };

  updateVisibility();
}

function renderExpiryAlerts(alertas) {
  const alertCount = document.querySelector("#expiry-count");
  const alertList = document.querySelector("#expiry-list");
  const emptyMessage = document.querySelector("#expiry-empty");
  const listNote = document.querySelector("#expiry-note");

  alertCount.textContent = numberFormatter.format(alertas.total);
  alertList.replaceChildren();
  emptyMessage.hidden = alertas.total !== 0;
  listNote.hidden = alertas.total <= alertas.membresias.length;

  alertas.membresias.forEach((alerta) => {
    const item = document.createElement("li");
    const name = document.createElement("span");
    const expiry = document.createElement("span");
    const date = new Date(`${alerta.fechaVencimiento}T00:00:00`);
    const formattedDate = new Intl.DateTimeFormat("es-MX", {
      day: "numeric",
      month: "short",
    }).format(date);
    const daysText = alerta.diasRestantes === 0
      ? "Vence hoy"
      : `Vence en ${alerta.diasRestantes} día${alerta.diasRestantes === 1 ? "" : "s"}`;

    name.textContent = alerta.socio;
    expiry.textContent = `${daysText} · ${formattedDate}`;
    item.append(name, expiry);
    alertList.append(item);
  });

  if (!listNote.hidden) {
    listNote.textContent = `Se muestran ${alertas.membresias.length} de ${numberFormatter.format(alertas.total)} membresías próximas a vencer.`;
  }
  applyListLimit(alertList);
}

function renderTodayCheckIns(checkInsHoy, totalCheckIns) {
  const checkInCount = document.querySelector("#checkins-count");
  const checkInList = document.querySelector("#checkins-list");
  const emptyMessage = document.querySelector("#checkins-empty");
  const listNote = document.querySelector("#checkins-note");

  checkInCount.textContent = numberFormatter.format(totalCheckIns);
  checkInList.replaceChildren();
  emptyMessage.hidden = totalCheckIns !== 0;
  listNote.hidden = totalCheckIns <= checkInsHoy.registros.length;

  checkInsHoy.registros.forEach((checkIn) => {
    const item = document.createElement("li");
    const name = document.createElement("span");
    const time = document.createElement("time");
    const date = new Date(checkIn.hora.replace(" ", "T"));

    name.textContent = checkIn.socio;
    time.dateTime = checkIn.hora.replace(" ", "T");
    time.textContent = new Intl.DateTimeFormat("es-MX", {
      hour: "2-digit",
      minute: "2-digit",
    }).format(date);
    item.append(name, time);
    checkInList.append(item);
  });

  if (!listNote.hidden) {
    listNote.textContent = `Se muestran los ${numberFormatter.format(checkInsHoy.registros.length)} check-ins más recientes de hoy.`;
  }
  applyListLimit(checkInList);
}

async function loadAdminMetrics() {
  const response = await fetch("../../config/dashboard_admin.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (!response.ok || !result.ok || !result.metricas || !result.alertas || !result.checkInsHoy) {
    throw new Error(result.mensaje || "No se pudieron cargar los indicadores.");
  }

  document.querySelector('[data-metric="membresiasActivas"]').textContent =
    numberFormatter.format(result.metricas.membresiasActivas);
  document.querySelector('[data-metric="membresiasProximas"]').textContent =
    numberFormatter.format(result.metricas.membresiasProximas);
  document.querySelector('[data-metric="membresiasVencidas"]').textContent =
    numberFormatter.format(result.metricas.membresiasVencidas);
  document.querySelector('[data-metric="accesosHoy"]').textContent =
    numberFormatter.format(result.metricas.accesosHoy);

  renderExpiryAlerts(result.alertas);
  renderTodayCheckIns(result.checkInsHoy, result.metricas.accesosHoy);
}

function renderMembers() {
  const tableBody = document.querySelector("#member-table-body");
  const emptyMessage = document.querySelector("#member-list-empty");
  const search = document.querySelector("#member-search").value.trim().toLocaleLowerCase("es");
  const selectedStatus = document.querySelector("#member-status-filter").value;
  const filteredMembers = memberRecords.filter((member) => {
    const matchesStatus = selectedStatus === "todos" || member.estado === selectedStatus;
    const searchableText = [
      member.nombre,
      member.apellidos,
      member.correo,
      member.telefono,
    ].filter(Boolean).join(" ").toLocaleLowerCase("es");
    return matchesStatus && searchableText.includes(search);
  });

  tableBody.replaceChildren();
  emptyMessage.hidden = filteredMembers.length > 0;
  document.querySelector("#member-total").textContent =
    `${numberFormatter.format(filteredMembers.length)} de ${numberFormatter.format(memberRecords.length)} socios`;

  filteredMembers.forEach((member) => {
    const row = document.createElement("tr");
    const identityCell = document.createElement("td");
    const identity = document.createElement("div");
    const name = document.createElement("strong");
    const identityEmail = document.createElement("span");
    const contactCell = document.createElement("td");
    const contact = document.createElement("span");
    const stateCell = document.createElement("td");
    const state = document.createElement("span");
    const dateCell = document.createElement("td");
    const actionsCell = document.createElement("td");
    const editButton = document.createElement("button");
    const statusButton = document.createElement("button");

    identity.className = "member-identity";
    name.textContent = `${member.nombre} ${member.apellidos}`;
    identityEmail.textContent = member.correo || "Sin correo";
    identity.append(name, identityEmail);

    if (member.foto) {
      const photo = document.createElement("img");
      photo.className = "member-avatar";
      photo.src = `../../config/foto_socio.php?id=${encodeURIComponent(member.idcliente)}`;
      photo.alt = "";
      photo.loading = "lazy";
      identity.prepend(photo);
    }

    identityCell.append(identity);
    contact.textContent = member.telefono || "Sin teléfono";
    contactCell.append(contact);
    state.className = `member-status ${member.estado === "Activo" ? "is-active" : "is-inactive"}`;
    state.textContent = member.estado || "Sin estado";
    stateCell.append(state);
    dateCell.textContent = member.fechaRegistro
      ? new Intl.DateTimeFormat("es-MX", { dateStyle: "medium" })
        .format(new Date(`${member.fechaRegistro}T00:00:00`))
      : "—";

    editButton.type = "button";
    editButton.className = "table-action";
    editButton.dataset.memberAction = "editar";
    editButton.dataset.memberId = member.idcliente;
    editButton.textContent = "Editar";

    statusButton.type = "button";
    statusButton.className = "table-action";
    statusButton.dataset.memberAction = member.estado === "Activo" ? "baja" : "reactivar";
    statusButton.dataset.memberId = member.idcliente;
    statusButton.textContent = member.estado === "Activo" ? "Dar de baja" : "Reactivar";

    actionsCell.className = "member-actions";
    actionsCell.append(editButton, statusButton);
    row.append(identityCell, contactCell, stateCell, dateCell, actionsCell);
    tableBody.append(row);
  });
  applyListLimit(tableBody);
}

function fillMembershipSelect(select, records, labelForRecord) {
  const placeholder = document.createElement("option");
  placeholder.value = "";
  placeholder.textContent = "Selecciona una opción";
  select.replaceChildren(placeholder);

  records.forEach((record) => {
    const option = document.createElement("option");
    option.value = record.idcliente ?? record.idplan;
    option.textContent = labelForRecord(record);
    select.append(option);
  });
}

function formatMembershipDate(value) {
  if (!value) {
    return "—";
  }
  return new Intl.DateTimeFormat("es-MX", { dateStyle: "medium" })
    .format(new Date(`${value}T00:00:00`));
}

function renderMemberships(data) {
  const planList = document.querySelector("#plan-list");
  const planEmpty = document.querySelector("#plan-empty");
  planList.replaceChildren();
  planEmpty.hidden = data.planes.length !== 0;
  data.planes.forEach((plan) => {
    const item = document.createElement("li");
    const info = document.createElement("div");
    const name = document.createElement("strong");
    const details = document.createElement("span");
    const actions = document.createElement("div");
    const editButton = document.createElement("button");
    const deleteButton = document.createElement("button");
    info.className = "plan-info";
    name.textContent = plan.nombreplan || "Plan sin nombre";
    details.textContent =
      `${moneyFormatter.format(Number(plan.costo))} · ${numberFormatter.format(Number(plan.duracionDias))} días`;
    info.append(name, details);
    actions.className = "plan-actions";
    editButton.type = "button";
    editButton.className = "table-action";
    editButton.dataset.planAction = "editar";
    editButton.dataset.planId = plan.idplan;
    editButton.textContent = "Editar";
    deleteButton.type = "button";
    deleteButton.className = "table-action";
    deleteButton.dataset.planAction = "eliminar";
    deleteButton.dataset.planId = plan.idplan;
    deleteButton.textContent = "Eliminar";
    actions.append(editButton, deleteButton);
    item.append(info, actions);
    planList.append(item);
  });

  fillMembershipSelect(
    document.querySelector("#membership-member"),
    data.socios,
    (member) => `${member.nombre} ${member.apellidos}`.trim(),
  );
  fillMembershipSelect(
    document.querySelector("#payment-member"),
    data.socios,
    (member) => `${member.nombre} ${member.apellidos}`.trim(),
  );
  fillMembershipSelect(
    document.querySelector("#membership-plan"),
    data.planes,
    (plan) => `${plan.nombreplan} · ${moneyFormatter.format(Number(plan.costo))} · ${numberFormatter.format(Number(plan.duracionDias))} días`,
  );
  document.querySelector("#assign-membership-button").disabled =
    data.planes.length === 0 || data.socios.length === 0;

  const membershipBody = document.querySelector("#membership-table-body");
  const membershipEmpty = document.querySelector("#membership-empty");
  const membershipNote = document.querySelector("#membership-note");
  membershipBody.replaceChildren();
  membershipEmpty.hidden = data.membresias.length !== 0;
  membershipNote.hidden = data.membresias.length < data.limiteHistorial;
  document.querySelector("#membership-total").textContent =
    `${numberFormatter.format(data.membresias.length)} membresías`;

  data.membresias.forEach((membership) => {
    const row = document.createElement("tr");
    const values = [
      membership.socio,
      membership.plan || "Plan sin nombre",
      formatMembershipDate(membership.fechaInicio),
      formatMembershipDate(membership.fechaVencimiento),
    ];
    values.forEach((value) => {
      const cell = document.createElement("td");
      cell.textContent = value;
      row.append(cell);
    });

    const statusCell = document.createElement("td");
    const status = document.createElement("span");
    status.className = `member-status ${membership.estadoMembresia === "Activa" ? "is-active" : "is-inactive"}`;
    status.textContent = membership.estadoMembresia || "Sin estado";
    statusCell.append(status);
    row.append(statusCell);

    const actionCell = document.createElement("td");
    if (membership.estadoMembresia === "Activa") {
      const cancelButton = document.createElement("button");
      cancelButton.type = "button";
      cancelButton.className = "table-action";
      cancelButton.dataset.membershipAction = "cancelar";
      cancelButton.dataset.membershipId = membership.idmembresia;
      cancelButton.textContent = "Cancelar";
      actionCell.append(cancelButton);
    } else {
      actionCell.textContent = "—";
    }
    row.append(actionCell);
    membershipBody.append(row);
  });

  if (!membershipNote.hidden) {
    membershipNote.textContent =
      `Se muestran las ${numberFormatter.format(data.limiteHistorial)} membresías más recientes.`;
  }
  applyListLimit(membershipBody);

  const paymentBody = document.querySelector("#payment-table-body");
  const paymentEmpty = document.querySelector("#payment-empty");
  const paymentNote = document.querySelector("#payment-note");
  paymentBody.replaceChildren();
  paymentEmpty.hidden = data.pagos.length !== 0;
  paymentNote.hidden = data.pagos.length < data.limiteHistorial;
  document.querySelector("#payment-total").textContent =
    `${numberFormatter.format(data.pagos.length)} pagos`;

  data.pagos.forEach((payment) => {
    const row = document.createElement("tr");
    const values = [
      formatMembershipDate(payment.fechaPago),
      payment.socio,
      moneyFormatter.format(Number(payment.montoPagado)),
      payment.metodoPago || "—",
      payment.registradoPor || "—",
    ];
    values.forEach((value) => {
      const cell = document.createElement("td");
      cell.textContent = value;
      row.append(cell);
    });
    paymentBody.append(row);
  });

  if (!paymentNote.hidden) {
    paymentNote.textContent =
      `Se muestran los ${numberFormatter.format(data.limiteHistorial)} pagos más recientes.`;
  }
  applyListLimit(paymentBody);
}

async function loadMembershipData() {
  const response = await fetch("../../config/membresias.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (
    !response.ok
    || !result.ok
    || !Array.isArray(result.planes)
    || !Array.isArray(result.socios)
    || !Array.isArray(result.membresias)
    || !Array.isArray(result.pagos)
  ) {
    throw new Error(result.mensaje || "No se pudo cargar la información de membresías.");
  }

  renderMemberships(result);
  return result;
}

async function submitMembershipAction(event, action, messageId) {
  event.preventDefault();
  const form = event.currentTarget;
  const submitButton = form.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  setStatusMessage(messageId, "");

  try {
    const datos = new FormData(form);
    datos.set("accion", action);
    const response = await fetch("../../config/membresias.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo completar la operación.");
    }

    if (form.id === "plan-form") {
      resetPlanForm();
    } else {
      form.reset();
    }
    setStatusMessage(messageId, result.mensaje, "success");
    try {
      await loadMembershipData();
    } catch (error) {
      const detail = error instanceof Error ? error.message : "Error desconocido.";
      setStatusMessage(
        messageId,
        `${result.mensaje} La información se guardó, pero no se pudo actualizar la lista: ${detail}`,
        "error",
      );
    }
  } catch (error) {
    setStatusMessage(
      messageId,
      error instanceof Error ? error.message : "No se pudo completar la operación.",
      "error",
    );
  } finally {
    submitButton.disabled = false;
  }
}

function resetPlanForm() {
  const form = document.querySelector("#plan-form");
  form.reset();
  document.querySelector("#plan-id").value = "";
  document.querySelector("#plan-action").value = "crearPlan";
  document.querySelector("#membership-title").textContent = "Agregar tipo de membresía";
  document.querySelector("#save-plan-button").textContent = "Guardar tipo";
  document.querySelector("#cancel-plan-edit").hidden = true;
}

async function loadMembers(showLoading = true) {
  if (showLoading) {
    setStatusMessage("members-message", "Cargando socios...");
  }

  const response = await fetch("../../config/socios.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (response.status === 401) {
    window.location.replace("../../index.html");
    return;
  }
  if (!response.ok || !result.ok || !Array.isArray(result.socios)) {
    throw new Error(result.mensaje || "No se pudo cargar la lista de socios.");
  }

  memberRecords = result.socios;
  renderMembers();
  if (showLoading) {
    setStatusMessage("members-message", "");
  }
}

function resetMemberForm() {
  const form = document.querySelector("#member-form");
  form.reset();
  document.querySelector("#member-id").value = "";
  document.querySelector("#member-action").value = "crear";
  document.querySelector("#member-email").required = true;
  document.querySelector("#member-password").required = true;
  document.querySelector("#member-email-required").hidden = false;
  document.querySelector("#member-password-required").hidden = false;
  document.querySelector("#members-title").textContent = "Registrar nuevo socio";
  document.querySelector("#save-member-button").textContent = "Registrar socio";
  document.querySelector("#cancel-member-edit").hidden = true;
  document.querySelector("#member-password-hint").textContent =
    "Obligatoria para crear la cuenta. Mínimo 8 caracteres.";
  document.querySelector("#member-photo-hint").textContent = "Opcional";
  document.querySelector("#member-photo-preview").hidden = true;
  document.querySelector("#member-photo-preview").removeAttribute("src");
  if (photoPreviewUrl) {
    URL.revokeObjectURL(photoPreviewUrl);
    photoPreviewUrl = "";
  }
}

function editMember(member) {
  document.querySelector("#member-id").value = member.idcliente;
  document.querySelector("#member-action").value = "actualizar";
  document.querySelector("#member-email").required = false;
  document.querySelector("#member-password").required = false;
  document.querySelector("#member-password").value = "";
  document.querySelector("#member-email-required").hidden = true;
  document.querySelector("#member-password-required").hidden = true;
  document.querySelector("#member-name").value = member.nombre || "";
  document.querySelector("#member-lastname").value = member.apellidos || "";
  document.querySelector("#member-phone").value = member.telefono || "";
  document.querySelector("#member-email").value = member.correo || "";
  document.querySelector("#emergency-name").value = member.contactoEmergencia || "";
  document.querySelector("#emergency-phone").value = member.telefonoEmergencia || "";
  document.querySelector("#emergency-relation").value = member.relacionEmergencia || "";
  document.querySelector("#member-weight").value = member.pesoKg || "";
  document.querySelector("#member-height").value = member.alturaCm || "";
  document.querySelector("#member-conditions").value = member.padecimientos || "";
  document.querySelector("#members-title").textContent = "Editar datos del socio";
  document.querySelector("#save-member-button").textContent = "Guardar cambios";
  document.querySelector("#cancel-member-edit").hidden = false;
  document.querySelector("#member-password-hint").textContent =
    "Opcional: deja vacío para conservar la contraseña. Si el socio aún no tiene cuenta, agrega una para habilitar su acceso.";
  document.querySelector("#member-photo-hint").textContent = member.foto
    ? "Deja el campo vacío para conservar la foto actual."
    : "El socio no tiene foto.";
  const preview = document.querySelector("#member-photo-preview");
  if (photoPreviewUrl) {
    URL.revokeObjectURL(photoPreviewUrl);
    photoPreviewUrl = "";
  }
  if (member.foto) {
    preview.src = `../../config/foto_socio.php?id=${encodeURIComponent(member.idcliente)}`;
    preview.hidden = false;
  } else {
    preview.hidden = true;
    preview.removeAttribute("src");
  }
  document.querySelector("#member-form").scrollIntoView({ behavior: "smooth", block: "start" });
}

async function changeMemberStatus(member, action) {
  if (action === "baja" && !window.confirm(`¿Dar de baja a ${member.nombre} ${member.apellidos}?`)) {
    return;
  }

  const datos = new FormData();
  datos.set("accion", action);
  datos.set("idcliente", member.idcliente);
  const response = await fetch("../../config/socios.php", {
    method: "POST",
    body: datos,
    headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
  });
  const result = await response.json();

  if (!response.ok || !result.ok) {
    throw new Error(result.mensaje || "No se pudo actualizar el estado del socio.");
  }

  setStatusMessage("members-message", result.mensaje, "success");
  await loadMembers(false);
}

async function loadDashboard() {
  try {
    const response = await fetch("../../config/sesion.php", {
      headers: { Accept: "application/json" },
      cache: "no-store",
    });
    const result = await response.json();

    if (response.status === 401 || !result.ok) {
      window.location.replace("../../index.html");
      return;
    }

    if (!response.ok || !result.usuario || !panelRoutes[result.usuario.rol]) {
      throw new Error(result.mensaje || "Respuesta de sesión no válida.");
    }

    if (typeof result.csrfToken !== "string") {
      throw new Error("No se pudo validar la sesión. Recarga la página.");
    }
    csrfToken = result.csrfToken;

    if (result.usuario.rol !== expectedRole) {
      window.location.replace(panelRoutes[result.usuario.rol]);
      return;
    }

    document.querySelectorAll("[data-user-name]").forEach((element) => {
      element.textContent = result.usuario.nombre;
    });
    const userEmail = document.querySelector("[data-user-email]");
    if (userEmail) {
      userEmail.textContent = result.usuario.correo;
    }

    const userRole = document.querySelector("[data-user-role]");
    if (userRole) {
      userRole.textContent = result.usuario.rol;
    }

    if (expectedRole === "Administrador" && document.querySelector("#overview-view")) {
      await loadAdminMetrics();
      if (document.querySelector("#notice-form")) {
        loadAdminNotices().catch((error) => {
          setStatusMessage(
            "admin-notices-message",
            error instanceof Error ? error.message : "No se pudieron cargar los avisos.",
            "error",
          );
        });
      }
    }

    dashboardContent.hidden = false;
    dashboardStatus.hidden = true;

    if (expectedRole === "Administrador" && document.querySelector("#member-form")) {
      loadMembers().catch((error) => {
        setStatusMessage("members-message", error instanceof Error ? error.message : "No se pudo cargar la lista de socios.", "error");
      });
    }

    if (expectedRole === "Administrador" && document.querySelector("#membership-form")) {
      loadMembershipData().catch((error) => {
        setStatusMessage(
          "membership-message",
          error instanceof Error ? error.message : "No se pudo cargar la información de membresías.",
          "error",
        );
      });
    }

    if (expectedRole === "Administrador" && document.querySelector("#checkin-form")) {
      loadAttendanceData().catch((error) => {
        setStatusMessage("checkin-message", error instanceof Error ? error.message : "No se pudo cargar la información de accesos.", "error");
      });
    }

    if (expectedRole === "Administrador" && document.querySelector("#report-attendance-body")) {
      loadReports().catch(() => { });
    }

    if (expectedRole === "Administrador" && document.querySelector("#user-form")) {
      loadUsers().catch((error) => {
        setStatusMessage("user-message", error instanceof Error ? error.message : "No se pudo cargar la lista de usuarios.", "error");
      });
    }

    if (expectedRole === "Administrador" && document.querySelector("#create-backup-button")) {
      loadBackups().catch((error) => {
        setStatusMessage("backup-message", error instanceof Error ? error.message : "No se pudo cargar la lista de respaldos.", "error");
      });
    }

    if (
      expectedRole === "Normal"
      && (
        document.querySelector("#user-home-view")
        || document.querySelector("#user-profile-view")
        || document.querySelector("#user-membership-view")
        || document.querySelector("#user-attendance-view")
      )
    ) {
      loadUserPortal().catch((error) => {
        showUserPortalGlobalMessage(
          error instanceof Error ? error.message : "No se pudo cargar tu información del gimnasio.",
          "error",
        );
      });
    }

    if (expectedRole === "Normal" && document.querySelector("#receipt-view")) {
      loadReceiptPage().catch((error) => {
        setStatusMessage(
          "receipt-message",
          error instanceof Error ? error.message : "No se pudo cargar el comprobante.",
          "error",
        );
      });
    }
  } catch (error) {
    dashboardStatus.textContent = error instanceof Error
      ? error.message
      : "No se pudo cargar el panel. Inténtalo de nuevo.";
    dashboardStatus.dataset.state = "error";
  }
}

document.querySelector("#member-search")?.addEventListener("input", renderMembers);
document.querySelector("#member-status-filter")?.addEventListener("change", renderMembers);

document.querySelector("#member-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const submitButton = document.querySelector("#save-member-button");
  submitButton.disabled = true;
  setStatusMessage("members-message", "");

  try {
    const response = await fetch("../../config/socios.php", {
      method: "POST",
      body: new FormData(event.currentTarget),
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo guardar el socio.");
    }

    resetMemberForm();
    setStatusMessage("members-message", result.mensaje, "success");
    await loadMembers(false);
  } catch (error) {
    setStatusMessage("members-message", error instanceof Error ? error.message : "No se pudo guardar el socio.", "error");
  } finally {
    submitButton.disabled = false;
  }
});

document.querySelector("#plan-form")?.addEventListener("submit", (event) => {
  const action = document.querySelector("#plan-action").value;
  submitMembershipAction(event, action, "membership-message");
});

document.querySelector("#cancel-plan-edit")?.addEventListener("click", resetPlanForm);

document.querySelector("#plan-list")?.addEventListener("click", async (event) => {
  const button = event.target.closest("button[data-plan-action]");
  if (!button) {
    return;
  }

  const plan = Array.from(document.querySelectorAll("#plan-list li")).find((item) =>
    item.querySelector(`[data-plan-id="${button.dataset.planId}"]`),
  );
  if (!plan) {
    setStatusMessage("membership-message", "No se encontró el tipo seleccionado.", "error");
    return;
  }

  if (button.dataset.planAction === "editar") {
    try {
      const data = await loadMembershipData();
      const selectedPlan = data.planes.find((record) => String(record.idplan) === button.dataset.planId);
      if (!selectedPlan) {
        setStatusMessage("membership-message", "No se encontró el tipo seleccionado.", "error");
        return;
      }

      document.querySelector("#plan-id").value = selectedPlan.idplan;
      document.querySelector("#plan-action").value = "editarPlan";
      document.querySelector("#plan-name").value = selectedPlan.nombreplan || "";
      document.querySelector("#plan-cost").value = selectedPlan.costo;
      document.querySelector("#plan-duration").value = selectedPlan.duracionDias;
      document.querySelector("#membership-title").textContent = "Editar tipo de membresía";
      document.querySelector("#save-plan-button").textContent = "Guardar cambios";
      document.querySelector("#cancel-plan-edit").hidden = false;
      document.querySelector("#plan-form").scrollIntoView({ behavior: "smooth", block: "start" });
    } catch (error) {
      setStatusMessage(
        "membership-message",
        error instanceof Error ? error.message : "No se pudo cargar el tipo para editar.",
        "error",
      );
    }
    return;
  }

  const planName = plan.querySelector(".plan-info strong").textContent;
  if (!window.confirm(`¿Eliminar el tipo de membresía "${planName}"? Solo se puede eliminar si aún no tiene membresías asociadas.`)) {
    return;
  }

  button.disabled = true;
  const datos = new FormData();
  datos.set("accion", "eliminarPlan");
  datos.set("idplan", button.dataset.planId);
  try {
    const response = await fetch("../../config/membresias.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo eliminar el tipo de membresía.");
    }

    setStatusMessage("membership-message", result.mensaje, "success");
    try {
      await loadMembershipData();
    } catch (error) {
      const detail = error instanceof Error ? error.message : "Error desconocido.";
      setStatusMessage(
        "membership-message",
        `${result.mensaje} La información se guardó, pero no se pudo actualizar la lista: ${detail}`,
        "error",
      );
    }
  } catch (error) {
    setStatusMessage(
      "membership-message",
      error instanceof Error ? error.message : "No se pudo eliminar el tipo de membresía.",
      "error",
    );
    button.disabled = false;
  }
});

document.querySelector("#membership-form")?.addEventListener("submit", (event) => {
  submitMembershipAction(event, "crearMembresia", "assign-message");
});

document.querySelector("#payment-form")?.addEventListener("submit", (event) => {
  submitMembershipAction(event, "registrarPago", "payment-message");
});

document.querySelector("#membership-table-body")?.addEventListener("click", async (event) => {
  const button = event.target.closest("button[data-membership-action='cancelar']");
  if (!button) {
    return;
  }

  if (!window.confirm("¿Cancelar esta membresía? El registro se conservará en el historial.")) {
    return;
  }

  button.disabled = true;
  const datos = new FormData();
  datos.set("accion", "cancelarMembresia");
  datos.set("idmembresia", button.dataset.membershipId);
  try {
    const response = await fetch("../../config/membresias.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo cancelar la membresía.");
    }

    setStatusMessage("assign-message", result.mensaje, "success");
    try {
      await loadMembershipData();
    } catch (error) {
      const detail = error instanceof Error ? error.message : "Error desconocido.";
      setStatusMessage(
        "assign-message",
        `${result.mensaje} La información se guardó, pero no se pudo actualizar la lista: ${detail}`,
        "error",
      );
    }
  } catch (error) {
    button.disabled = false;
    setStatusMessage(
      "assign-message",
      error instanceof Error ? error.message : "No se pudo cancelar la membresía.",
      "error",
    );
  }
});

document.querySelector("#cancel-member-edit")?.addEventListener("click", resetMemberForm);

document.querySelector("#member-photo")?.addEventListener("change", (event) => {
  const file = event.currentTarget.files[0];
  const preview = document.querySelector("#member-photo-preview");

  if (photoPreviewUrl) {
    URL.revokeObjectURL(photoPreviewUrl);
    photoPreviewUrl = "";
  }
  if (file) {
    photoPreviewUrl = URL.createObjectURL(file);
    preview.src = photoPreviewUrl;
    preview.hidden = false;
  }
});

document.querySelector("#member-table-body")?.addEventListener("click", async (event) => {
  const button = event.target.closest("button[data-member-action]");
  if (!button) {
    return;
  }

  const member = memberRecords.find((record) => String(record.idcliente) === button.dataset.memberId);
  if (!member) {
    setStatusMessage("members-message", "No se encontró el socio seleccionado.", "error");
    return;
  }

  if (button.dataset.memberAction === "editar") {
    editMember(member);
    return;
  }

  button.disabled = true;
  try {
    await changeMemberStatus(member, button.dataset.memberAction);
  } catch (error) {
    setStatusMessage("members-message", error instanceof Error ? error.message : "No se pudo actualizar al socio.", "error");
  } finally {
    button.disabled = false;
  }
});

let attendanceRecords = [];

function renderAttendance() {
  const tableBody = document.querySelector("#attendance-table-body");
  const emptyMessage = document.querySelector("#attendance-empty");
  const search = document.querySelector("#attendance-search")?.value.trim().toLocaleLowerCase("es") || "";

  const filtered = attendanceRecords.filter((record) => {
    return record.socio.toLocaleLowerCase("es").includes(search);
  });

  tableBody.replaceChildren();
  emptyMessage.hidden = filtered.length > 0;
  document.querySelector("#attendance-total").textContent =
    `${numberFormatter.format(filtered.length)} registros`;

  filtered.forEach((record) => {
    const row = document.createElement("tr");
    const nameCell = document.createElement("td");
    const dateCell = document.createElement("td");
    nameCell.textContent = record.socio;
    const date = new Date(record.fechaHoraEntrada.replace(" ", "T"));
    dateCell.textContent = new Intl.DateTimeFormat("es-MX", {
      dateStyle: "medium",
      timeStyle: "short",
    }).format(date);
    row.append(nameCell, dateCell);
    tableBody.append(row);
  });
  applyListLimit(tableBody);
}

async function loadAttendanceData() {
  const response = await fetch("../../config/accesos.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (!response.ok || !result.ok) {
    throw new Error(result.mensaje || "No se pudo cargar la información de accesos.");
  }

  const select = document.querySelector("#checkin-member");
  if (select) {
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Selecciona un socio";
    select.replaceChildren(placeholder);
    result.socios.forEach((socio) => {
      const option = document.createElement("option");
      option.value = socio.idcliente;
      option.textContent = `${socio.nombre} ${socio.apellidos}`.trim();
      select.append(option);
    });
  }

  attendanceRecords = result.asistencias;
  renderAttendance();
}

document.querySelector("#checkin-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  const submitButton = document.querySelector("#checkin-button");
  submitButton.disabled = true;
  setStatusMessage("checkin-message", "");

  try {
    const datos = new FormData(form);
    datos.set("accion", "registrarEntrada");
    const response = await fetch("../../config/accesos.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo registrar la entrada.");
    }

    form?.reset();
    setStatusMessage("checkin-message", result.mensaje, "success");
    await loadAttendanceData();
  } catch (error) {
    setStatusMessage("checkin-message", error instanceof Error ? error.message : "No se pudo registrar la entrada.", "error");
  } finally {
    submitButton.disabled = false;
  }
});

document.querySelector("#attendance-search")?.addEventListener("input", renderAttendance);

async function loadReports(params = {}) {
  const url = new URL("../../config/reportes.php", window.location.href);
  Object.entries(params).forEach(([key, value]) => {
    if (value) url.searchParams.set(key, value);
  });

  const response = await fetch(url.toString(), {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (!response.ok || !result.ok) {
    throw new Error(result.mensaje || "No se pudieron cargar los reportes.");
  }

  const em = result.estadoMembresias;
  const setCounter = (id, value) => {
    const el = document.querySelector(`#${id}`);
    if (el) el.textContent = numberFormatter.format(value);
  };
  setCounter("report-activas", em.activas);
  setCounter("report-proximas", em.proximasVencer);
  setCounter("report-vencidas", em.vencidas);
  setCounter("report-canceladas", em.canceladas);

  ["report-asist-cliente", "report-pago-cliente"].forEach((selectId) => {
    const select = document.querySelector(`#${selectId}`);
    if (!select) return;
    const currentValue = select.value;
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Todos";
    select.replaceChildren(placeholder);
    result.clientes.forEach((cliente) => {
      const option = document.createElement("option");
      option.value = cliente.idcliente;
      option.textContent = `${cliente.nombre} ${cliente.apellidos}`.trim();
      select.append(option);
    });
    select.value = currentValue || "";
  });

  const attBody = document.querySelector("#report-attendance-body");
  const attEmpty = document.querySelector("#report-attendance-empty");
  if (attBody) {
    attBody.replaceChildren();
    attEmpty.hidden = result.asistencias.length > 0;
    document.querySelector("#report-attendance-total").textContent =
      `${numberFormatter.format(result.asistencias.length)} registros`;

    result.asistencias.forEach((record) => {
      const row = document.createElement("tr");
      const nameCell = document.createElement("td");
      const dateCell = document.createElement("td");
      nameCell.textContent = record.socio;
      const date = new Date(record.fechaHoraEntrada.replace(" ", "T"));
      dateCell.textContent = new Intl.DateTimeFormat("es-MX", {
        dateStyle: "medium",
        timeStyle: "short",
      }).format(date);
      row.append(nameCell, dateCell);
      attBody.append(row);
    });
    applyListLimit(attBody);
  }

  const payBody = document.querySelector("#report-payment-body");
  const payEmpty = document.querySelector("#report-payment-empty");
  if (payBody) {
    payBody.replaceChildren();
    payEmpty.hidden = result.pagos.length > 0;
    document.querySelector("#report-payment-total").textContent =
      `${numberFormatter.format(result.pagos.length)} pagos`;

    result.pagos.forEach((payment) => {
      const row = document.createElement("tr");
      const values = [
        formatMembershipDate(payment.fechaPago),
        payment.socio,
        moneyFormatter.format(Number(payment.montoPagado)),
        payment.metodoPago || "—",
        payment.referencia || "—",
        payment.registradoPor || "—",
      ];
      values.forEach((value) => {
        const cell = document.createElement("td");
        cell.textContent = value;
        row.append(cell);
      });
      payBody.append(row);
    });
    applyListLimit(payBody);
  }

  return result;
}

function applyReportFilters() {
  loadReports({
    asist_desde: document.querySelector("#report-asist-desde")?.value || "",
    asist_hasta: document.querySelector("#report-asist-hasta")?.value || "",
    asist_cliente: document.querySelector("#report-asist-cliente")?.value || "",
    pago_desde: document.querySelector("#report-pago-desde")?.value || "",
    pago_hasta: document.querySelector("#report-pago-hasta")?.value || "",
    pago_cliente: document.querySelector("#report-pago-cliente")?.value || "",
  }).catch(() => { });
}

document.querySelector("#report-asist-filter")?.addEventListener("click", applyReportFilters);
document.querySelector("#report-pago-filter")?.addEventListener("click", applyReportFilters);

let userRecords = [];

function renderUsers() {
  const tableBody = document.querySelector("#user-table-body");
  const emptyMessage = document.querySelector("#user-list-empty");
  if (!tableBody) return;

  tableBody.replaceChildren();
  emptyMessage.hidden = userRecords.length > 0;
  document.querySelector("#user-total").textContent =
    `${numberFormatter.format(userRecords.length)} usuarios`;

  userRecords.forEach((user) => {
    const row = document.createElement("tr");
    const idCell = document.createElement("td");
    const nameCell = document.createElement("td");
    const emailCell = document.createElement("td");
    const roleCell = document.createElement("td");
    const actionsCell = document.createElement("td");

    idCell.textContent = user.idusuario;
    nameCell.textContent = user.nombre;
    emailCell.textContent = user.correo || "—";

    const roleBadge = document.createElement("span");
    roleBadge.className = `member-status ${user.nombreRol === "Administrador" ? "is-active" : "is-inactive"}`;
    roleBadge.textContent = user.nombreRol;
    roleCell.append(roleBadge);

    const editButton = document.createElement("button");
    editButton.type = "button";
    editButton.className = "table-action";
    editButton.dataset.userAction = "editar";
    editButton.dataset.userId = user.idusuario;
    editButton.textContent = "Editar";

    const deleteButton = document.createElement("button");
    deleteButton.type = "button";
    deleteButton.className = "table-action table-action-danger";
    deleteButton.dataset.userAction = "eliminar";
    deleteButton.dataset.userId = user.idusuario;
    deleteButton.textContent = "Eliminar";

    actionsCell.className = "member-actions";
    actionsCell.append(editButton, deleteButton);
    row.append(idCell, nameCell, emailCell, roleCell, actionsCell);
    tableBody.append(row);
  });
  applyListLimit(tableBody);
}

async function loadUsers() {
  const response = await fetch("../../config/usuarios.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (!response.ok || !result.ok) {
    throw new Error(result.mensaje || "No se pudo cargar la lista de usuarios.");
  }

  userRecords = result.usuarios;

  const roleSelect = document.querySelector("#user-role");
  if (roleSelect) {
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Selecciona un rol";
    roleSelect.replaceChildren(placeholder);
    result.roles.forEach((role) => {
      const option = document.createElement("option");
      option.value = role.idrole;
      option.textContent = role.nombreRol;
      roleSelect.append(option);
    });
  }

  renderUsers();
}

function resetUserForm() {
  const form = document.querySelector("#user-form");
  if (!form) return;
  form.reset();
  document.querySelector("#user-id").value = "";
  document.querySelector("#user-form-action").value = "crearUsuario";
  document.querySelector("#user-form-title").textContent = "Crear usuario";
  document.querySelector("#save-user-button").textContent = "Crear usuario";
  document.querySelector("#cancel-user-edit").hidden = true;
  document.querySelector("#user-password").required = true;
  document.querySelector("#user-password-required").hidden = false;
  document.querySelector("#user-password-hint").textContent = "Mínimo 8 caracteres.";
}

document.querySelector("#user-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const submitButton = document.querySelector("#save-user-button");
  submitButton.disabled = true;
  setStatusMessage("user-message", "");

  try {
    const action = document.querySelector("#user-form-action").value;
    const datos = new FormData(event.currentTarget);
    datos.set("accion", action);
    const response = await fetch("../../config/usuarios.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo guardar el usuario.");
    }

    resetUserForm();
    setStatusMessage("user-message", result.mensaje, "success");
    await loadUsers();
  } catch (error) {
    setStatusMessage("user-message", error instanceof Error ? error.message : "No se pudo guardar el usuario.", "error");
  } finally {
    submitButton.disabled = false;
  }
});

document.querySelector("#cancel-user-edit")?.addEventListener("click", resetUserForm);

document.querySelector("#user-table-body")?.addEventListener("click", async (event) => {
  const button = event.target.closest("button[data-user-action]");
  if (!button) return;

  const user = userRecords.find((record) => String(record.idusuario) === button.dataset.userId);
  if (!user) {
    setStatusMessage("user-message", "No se encontró el usuario seleccionado.", "error");
    return;
  }

  if (button.dataset.userAction === "editar") {
    document.querySelector("#user-id").value = user.idusuario;
    document.querySelector("#user-form-action").value = "editarUsuario";
    document.querySelector("#user-name").value = user.nombre;
    document.querySelector("#user-email").value = user.correo || "";
    document.querySelector("#user-password").value = "";
    document.querySelector("#user-password").required = false;
    document.querySelector("#user-password-required").hidden = true;
    document.querySelector("#user-password-hint").textContent = "Dejar vacío para conservar la contraseña actual.";
    document.querySelector("#user-role").value = user.idrole;
    document.querySelector("#user-form-title").textContent = "Editar usuario";
    document.querySelector("#save-user-button").textContent = "Guardar cambios";
    document.querySelector("#cancel-user-edit").hidden = false;
    document.querySelector("#user-form").scrollIntoView({ behavior: "smooth", block: "start" });
    return;
  }

  if (button.dataset.userAction === "eliminar") {
    if (!window.confirm(`¿Eliminar al usuario "${user.nombre}"? Esta acción no se puede deshacer.`)) {
      return;
    }

    button.disabled = true;
    try {
      const datos = new FormData();
      datos.set("accion", "eliminarUsuario");
      datos.set("idusuario", user.idusuario);
      const response = await fetch("../../config/usuarios.php", {
        method: "POST",
        body: datos,
        headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
      });
      const result = await response.json();

      if (!response.ok || !result.ok) {
        throw new Error(result.mensaje || "No se pudo eliminar el usuario.");
      }

      setStatusMessage("user-message", result.mensaje, "success");
      await loadUsers();
    } catch (error) {
      setStatusMessage("user-message", error instanceof Error ? error.message : "No se pudo eliminar el usuario.", "error");
      button.disabled = false;
    }
  }
});

function formatFileSize(bytes) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

async function loadBackups() {
  const response = await fetch("../../config/respaldo.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (!response.ok || !result.ok) {
    throw new Error(result.mensaje || "No se pudo cargar la lista de respaldos.");
  }

  const tableBody = document.querySelector("#backup-table-body");
  const emptyMessage = document.querySelector("#backup-empty");
  if (!tableBody) return;

  tableBody.replaceChildren();
  emptyMessage.hidden = result.respaldos.length > 0;
  document.querySelector("#backup-total").textContent =
    `${numberFormatter.format(result.respaldos.length)} respaldos`;

  result.respaldos.forEach((backup) => {
    const row = document.createElement("tr");
    const nameCell = document.createElement("td");
    const sizeCell = document.createElement("td");
    const dateCell = document.createElement("td");
    const actionsCell = document.createElement("td");

    nameCell.textContent = backup.nombre;
    nameCell.className = "text-strong";
    sizeCell.textContent = formatFileSize(backup.tamano);
    dateCell.textContent = backup.fecha;

    const restoreButton = document.createElement("button");
    restoreButton.type = "button";
    restoreButton.className = "table-action table-action-warning";
    restoreButton.dataset.backupAction = "restaurar";
    restoreButton.dataset.backupFile = backup.nombre;
    restoreButton.textContent = "Restaurar";

    actionsCell.className = "member-actions";
    actionsCell.append(restoreButton);
    row.append(nameCell, sizeCell, dateCell, actionsCell);
    tableBody.append(row);
  });
  applyListLimit(tableBody);
}

document.querySelector("#create-backup-button")?.addEventListener("click", async () => {
  const btn = document.querySelector("#create-backup-button");
  btn.disabled = true;
  setStatusMessage("backup-message", "Generando respaldo...");

  try {
    const datos = new FormData();
    datos.set("accion", "crearRespaldo");
    const response = await fetch("../../config/respaldo.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo generar el respaldo.");
    }

    setStatusMessage("backup-message", result.mensaje, "success");
    await loadBackups();
  } catch (error) {
    setStatusMessage("backup-message", error instanceof Error ? error.message : "No se pudo generar el respaldo.", "error");
  } finally {
    btn.disabled = false;
  }
});

document.querySelector("#backup-table-body")?.addEventListener("click", async (event) => {
  const button = event.target.closest("button[data-backup-action='restaurar']");
  if (!button) return;

  const fileName = button.dataset.backupFile;
  if (!window.confirm(`¿Restaurar la base de datos desde "${fileName}"?\n\nEsta acción reemplazará toda la base de datos actual. Se recomienda generar un respaldo previo.`)) {
    return;
  }

  button.disabled = true;
  setStatusMessage("backup-message", "Restaurando respaldo...");

  try {
    const datos = new FormData();
    datos.set("accion", "restaurarRespaldo");
    datos.set("archivo", fileName);
    const response = await fetch("../../config/respaldo.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo restaurar el respaldo.");
    }

    setStatusMessage("backup-message", result.mensaje, "success");
  } catch (error) {
    setStatusMessage("backup-message", error instanceof Error ? error.message : "No se pudo restaurar el respaldo.", "error");
  } finally {
    button.disabled = false;
  }
});

let userPortalData = null;
let currentReceiptData = null;
let userCalendarDate = new Date();
userCalendarDate.setDate(1);

function showUserPortalGlobalMessage(message, state = "") {
  const el = document.querySelector("#user-global-message");
  if (!el) return;
  setStatusMessage("user-global-message", message, state);
  el.hidden = !message;
}

// Normaliza a ASCII imprimible y escapa caracteres reservados para PDF Type1
function escapePdfText(text) {
  return String(text)
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .replace(/[^\x20-\x7e]/g, " ")
    .replace(/\\/g, "\\\\")
    .replace(/\(/g, "\\(")
    .replace(/\)/g, "\\)");
}

// Genera un PDF 1.4 mínimo en memoria con tabla xref para descarga local
function downloadReceiptPdf(comp) {
  const lines = [
    { y: 760, size: 18, font: "F2", text: "GIMNASIO - COMPROBANTE DE PAGO" },
    { y: 738, size: 10, font: "F1", text: "Recibo electronico de membresia y servicios" },
    { y: 718, size: 10, font: "F1", text: "-".repeat(78) },
    { y: 692, size: 12, font: "F2", text: `Folio de comprobante: ${comp.folio}` },
    { y: 672, size: 11, font: "F1", text: `Fecha de pago: ${comp.fechaPago || "-"}` },
    { y: 652, size: 11, font: "F1", text: `Socio: ${comp.socio || "-"}` },
    { y: 632, size: 11, font: "F1", text: `Matricula: ${comp.matricula || "-"}` },
    { y: 612, size: 11, font: "F1", text: `Metodo de pago: ${comp.metodoPago || "-"}` },
    { y: 592, size: 11, font: "F1", text: `Referencia: ${comp.referencia || "N/A"}` },
    { y: 572, size: 11, font: "F1", text: `Registrado por: ${comp.registradoPor || "-"}` },
    { y: 548, size: 10, font: "F1", text: "-".repeat(78) },
    { y: 520, size: 15, font: "F2", text: `TOTAL PAGADO: $${Number(comp.montoPagado).toFixed(2)} MXN` },
    { y: 495, size: 11, font: "F2", text: "Estado: PAGADO" },
    { y: 450, size: 9, font: "F1", text: `Generado el ${new Date().toLocaleString("es-MX")}` },
  ];

  let stream = "BT\n";
  lines.forEach((line) => {
    stream += `/${line.font} ${line.size} Tf\n1 0 0 1 56 ${line.y} Tm\n(${escapePdfText(line.text)}) Tj\n`;
  });
  stream += "ET\n";

  const objects = [
    "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
    "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
    "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>\nendobj\n",
    `4 0 obj\n<< /Length ${stream.length} >>\nstream\n${stream}endstream\nendobj\n`,
    "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n",
    "6 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n",
  ];

  let pdf = "%PDF-1.4\n";
  const offsets = [0];
  objects.forEach((obj, idx) => {
    offsets[idx + 1] = pdf.length;
    pdf += obj;
  });
  const xrefPos = pdf.length;
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  for (let i = 1; i <= objects.length; i += 1) {
    pdf += `${String(offsets[i]).padStart(10, "0")} 00000 n \n`;
  }
  pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefPos}\n%%EOF`;

  const blob = new Blob([pdf], { type: "application/pdf" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = `comprobante_pago_${comp.idpagos}.pdf`;
  document.body.append(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function renderUserQr(codigoAcceso, salt = "") {
  const container = document.querySelector("#user-qr-container");
  const matriculaEl = document.querySelector("#user-matricula");
  const tokenEl = document.querySelector("#user-qr-token");
  if (!container || !codigoAcceso) return;

  const dynamicPayload = salt
    ? `${codigoAcceso.qrPayload}|${salt}`
    : codigoAcceso.qrPayload;

  container.replaceChildren();
  if (typeof window.createQrSvg === "function") {
    container.append(window.createQrSvg(dynamicPayload, 168));
  }
  if (matriculaEl) {
    matriculaEl.textContent = codigoAcceso.matricula || "—";
  }
  if (tokenEl) {
    const hhmmss = new Intl.DateTimeFormat("es-MX", {
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit",
    }).format(new Date());
    tokenEl.textContent = `Pase activo · ${hhmmss}`;
  }
}

function renderUserHome(data) {
  if (!document.querySelector("#user-home-view")) return;
  const mem = data.membresiaActual;
  const planNameEl = document.querySelector("#home-plan-name");
  const statusEl = document.querySelector("#home-plan-status");
  const daysEl = document.querySelector("#home-days-remaining");
  const captionEl = document.querySelector("#home-days-caption");
  const expiryEl = document.querySelector("#home-expiry-date");

  if (!mem) {
    planNameEl.textContent = "Sin membresía activa";
    statusEl.textContent = "Inactiva";
    statusEl.className = "member-status is-inactive";
    daysEl.textContent = "0";
    daysEl.className = "days-counter-number is-expired";
    captionEl.textContent = "Días restantes";
    expiryEl.textContent = data.clienteVinculado
      ? "Contrata un plan para habilitar tu acceso."
      : "Cuenta aún no vinculada a un registro de socio.";
  } else {
    planNameEl.textContent = mem.nombreplan;
    statusEl.textContent = mem.estadoMembresia;
    statusEl.className = `member-status ${mem.vigente ? "is-active" : "is-inactive"}`;

    daysEl.textContent = numberFormatter.format(mem.diasRestantes);
    if (!mem.vigente) {
      daysEl.className = "days-counter-number is-expired";
      captionEl.textContent = "Membresía sin vigencia";
    } else if (mem.diasRestantes <= 5) {
      daysEl.className = "days-counter-number is-warning";
      captionEl.textContent = mem.diasRestantes === 1 ? "Día restante" : "Días restantes";
    } else {
      daysEl.className = "days-counter-number";
      captionEl.textContent = mem.diasRestantes === 1 ? "Día restante" : "Días restantes";
    }
    expiryEl.textContent = `Vence el ${formatMembershipDate(mem.fechaVencimiento)}`;
  }

  renderUserQr(data.codigoAcceso);

  const noticesList = document.querySelector("#user-notices-list");
  const noticesEmpty = document.querySelector("#user-notices-empty");
  noticesList.replaceChildren();
  const avisos = Array.isArray(data.avisos) ? data.avisos : [];
  noticesEmpty.hidden = avisos.length > 0;

  avisos.forEach((aviso) => {
    const li = document.createElement("li");
    const tipo = aviso.tipo === "urgente" ? "is-urgente" : aviso.tipo === "alerta" ? "is-alerta" : "";
    li.className = `notice-item ${tipo}`.trim();
    const title = document.createElement("strong");
    const text = document.createElement("p");
    title.textContent = aviso.titulo;
    text.textContent = aviso.mensaje;
    li.append(title, text);
    noticesList.append(li);
  });
}

function renderUserProfile(data) {
  if (!document.querySelector("#user-profile-view")) return;
  const cliente = data.cliente;
  const displayName = cliente?.nombreCompleto || data.usuario.nombre || "Socio";
  const initial = displayName.trim().charAt(0).toUpperCase() || "S";

  document.querySelector("#profile-full-name").textContent = displayName;
  document.querySelector("#profile-email-display").textContent = data.usuario.correo || "—";
  document.querySelector("#profile-since-display").textContent = cliente?.fechaRegistro
    ? `Socio desde el ${formatMembershipDate(cliente.fechaRegistro)}`
    : "Cuenta de acceso general";
  document.querySelector("#profile-matricula-badge").textContent = data.codigoAcceso?.matricula || "—";

  const photoImg = document.querySelector("#profile-photo-img");
  const photoFallback = document.querySelector("#profile-avatar-fallback");
  photoFallback.textContent = initial;

  if (cliente?.tieneFoto) {
    photoImg.src = `../../config/foto_socio.php?mio=1&t=${Date.now()}`;
    photoImg.hidden = false;
    photoFallback.hidden = true;
  } else {
    photoImg.hidden = true;
    photoImg.removeAttribute("src");
    photoFallback.hidden = false;
  }

  const profileForm = document.querySelector("#user-profile-form");
  const saveProfileBtn = document.querySelector("#save-user-profile-btn");
  if (!data.clienteVinculado) {
    profileForm.querySelectorAll("input").forEach((inp) => { inp.disabled = true; });
    saveProfileBtn.disabled = true;
    setStatusMessage(
      "user-profile-message",
      "Tu usuario aún no está vinculado a un perfil de socio. Pide en recepción registrar tu correo en Clientes.",
    );
  } else {
    profileForm.querySelectorAll("input").forEach((inp) => { inp.disabled = false; });
    saveProfileBtn.disabled = false;
    document.querySelector("#profile-phone").value = cliente.telefono || "";
    document.querySelector("#profile-emergency-name").value = cliente.contactoEmergencia || "";
    document.querySelector("#profile-emergency-phone").value = cliente.telefonoEmergencia || "";
    document.querySelector("#profile-emergency-relation").value = cliente.relacionEmergencia || "";
  }

  document.querySelector("#sec-email").value = data.usuario.correo || "";
  document.querySelector("#sec-recovery-email").value = cliente?.correoRecuperacion || "";
}

function renderUserMembershipAndPayments(data) {
  if (!document.querySelector("#user-membership-view")) return;
  const mem = data.membresiaActual;
  const detailStatus = document.querySelector("#detail-plan-status");
  const detailBody = document.querySelector("#detail-plan-body");
  const detailEmpty = document.querySelector("#detail-plan-empty");

  if (!mem) {
    detailStatus.textContent = "Sin plan";
    detailStatus.className = "member-status is-inactive";
    detailBody.hidden = true;
    detailEmpty.hidden = false;
  } else {
    detailBody.hidden = false;
    detailEmpty.hidden = true;
    detailStatus.textContent = mem.estadoMembresia;
    detailStatus.className = `member-status ${mem.vigente ? "is-active" : "is-inactive"}`;

    document.querySelector("#detail-plan-name").textContent = mem.nombreplan;
    document.querySelector("#detail-plan-cost").textContent =
      `${moneyFormatter.format(mem.costo)} · ${numberFormatter.format(mem.duracionDias)} días`;
    document.querySelector("#detail-plan-start").textContent = formatMembershipDate(mem.fechaInicio);
    document.querySelector("#detail-plan-end").textContent = formatMembershipDate(mem.fechaVencimiento);
    document.querySelector("#detail-plan-days").textContent = mem.vigente
      ? `${numberFormatter.format(mem.diasRestantes)} días`
      : "0 días (sin vigencia)";

    const perksList = document.querySelector("#detail-plan-perks");
    perksList.replaceChildren();
    (mem.beneficios || []).forEach((perk) => {
      const li = document.createElement("li");
      li.textContent = perk;
      perksList.append(li);
    });
  }

  const catalogGrid = document.querySelector("#user-plan-catalog");
  const catalogEmpty = document.querySelector("#user-plan-catalog-empty");
  catalogGrid.replaceChildren();
  const planes = Array.isArray(data.planes) ? data.planes : [];
  catalogEmpty.hidden = planes.length > 0;

  planes.forEach((plan) => {
    const isCurrent = Boolean(mem && mem.vigente && mem.idplan === plan.idplan);
    const card = document.createElement("article");
    card.className = `plan-catalog-card ${isCurrent ? "is-current" : ""}`.trim();

    const header = document.createElement("div");
    const title = document.createElement("h3");
    title.className = "plan-catalog-title";
    title.textContent = plan.nombreplan;
    const price = document.createElement("p");
    price.className = "plan-catalog-price";
    price.textContent = moneyFormatter.format(plan.costo);
    const dur = document.createElement("p");
    dur.className = "plan-catalog-duration";
    dur.textContent = `Vigencia de ${numberFormatter.format(plan.duracionDias)} días`;
    header.append(title, price, dur);

    const perksUl = document.createElement("ul");
    perksUl.className = "plan-perks-list";
    (plan.beneficios || []).slice(0, 3).forEach((b) => {
      const li = document.createElement("li");
      li.textContent = b;
      perksUl.append(li);
    });

    const actions = document.createElement("div");
    actions.className = "plan-catalog-actions";

    const renewBtn = document.createElement("button");
    renewBtn.type = "button";
    renewBtn.className = "primary-button user-primary-btn btn-compact";
    renewBtn.dataset.planModalAction = "renovarMembresia";
    renewBtn.dataset.planId = plan.idplan;
    renewBtn.disabled = !data.clienteVinculado;
    renewBtn.textContent = mem && mem.vigente ? "Renovar / Extender" : "Contratar en línea";

    const changeBtn = document.createElement("button");
    changeBtn.type = "button";
    changeBtn.className = "secondary-button btn-compact";
    changeBtn.dataset.planModalAction = "solicitarCambioPlan";
    changeBtn.dataset.planId = plan.idplan;
    changeBtn.disabled = !data.clienteVinculado || isCurrent;
    changeBtn.textContent = isCurrent ? "Plan actual" : "Solicitar cambio";

    actions.append(renewBtn, changeBtn);
    card.append(header, perksUl, actions);
    catalogGrid.append(card);
  });

  const reqWrap = document.querySelector("#user-requests-wrap");
  const reqList = document.querySelector("#user-requests-list");
  const solicitudes = Array.isArray(data.solicitudes) ? data.solicitudes : [];
  reqWrap.hidden = solicitudes.length === 0;
  reqList.replaceChildren();
  solicitudes.forEach((sol) => {
    const li = document.createElement("li");
    li.className = "notice-item";
    const strong = document.createElement("strong");
    strong.textContent = `${sol.tipoSolicitud}: ${sol.nombreplan} · ${sol.estado}`;
    const p = document.createElement("p");
    p.textContent = sol.comentario
      ? `${sol.fechaSolicitud} — ${sol.comentario}`
      : `Enviada el ${sol.fechaSolicitud}`;
    li.append(strong, p);
    reqList.append(li);
  });

  const payBody = document.querySelector("#user-payments-body");
  const payEmpty = document.querySelector("#user-payments-empty");
  const pagos = Array.isArray(data.pagos) ? data.pagos : [];
  payBody.replaceChildren();
  payEmpty.hidden = pagos.length > 0;
  document.querySelector("#user-payments-total").textContent =
    `${numberFormatter.format(pagos.length)} pagos`;

  pagos.forEach((pago) => {
    const row = document.createElement("tr");
    const values = [
      `#${String(pago.idpagos).padStart(6, "0")}`,
      formatMembershipDate(pago.fechaPago),
      moneyFormatter.format(Number(pago.montoPagado)),
      pago.metodoPago || "—",
      pago.referencia || "—",
    ];
    values.forEach((val) => {
      const td = document.createElement("td");
      td.textContent = val;
      row.append(td);
    });

    const pdfCell = document.createElement("td");
    pdfCell.className = "member-actions";
    const pdfBtn = document.createElement("button");
    pdfBtn.type = "button";
    pdfBtn.className = "table-action";
    pdfBtn.dataset.downloadReceiptId = pago.idpagos;
    pdfBtn.textContent = "Descargar PDF";

    const ticketLink = document.createElement("a");
    ticketLink.className = "table-action";
    ticketLink.href = `comprobante.html?id=${encodeURIComponent(pago.idpagos)}`;
    ticketLink.textContent = "Ver ticket";

    pdfCell.append(pdfBtn, ticketLink);
    row.append(pdfCell);
    payBody.append(row);
  });
  applyListLimit(payBody);
}

function renderUserAttendanceCalendar(asistencias) {
  const calendarEl = document.querySelector("#user-attendance-calendar");
  const labelEl = document.querySelector("#cal-month-label");
  if (!calendarEl || !labelEl) return;

  const year = userCalendarDate.getFullYear();
  const month = userCalendarDate.getMonth();
  labelEl.textContent = new Intl.DateTimeFormat("es-MX", {
    month: "long",
    year: "numeric",
  }).format(userCalendarDate);

  const attendedDays = new Set();
  (asistencias || []).forEach((item) => {
    if (!item.fechaHoraEntrada) return;
    const d = new Date(item.fechaHoraEntrada.replace(" ", "T"));
    if (d.getFullYear() === year && d.getMonth() === month) {
      attendedDays.add(d.getDate());
    }
  });

  calendarEl.replaceChildren();
  ["Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom"].forEach((dayName) => {
    const wd = document.createElement("div");
    wd.className = "calendar-weekday";
    wd.textContent = dayName;
    calendarEl.append(wd);
  });

  const firstDayJs = new Date(year, month, 1).getDay();
  const offset = (firstDayJs + 6) % 7;
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const today = new Date();

  for (let i = 0; i < offset; i += 1) {
    const empty = document.createElement("div");
    empty.className = "calendar-day is-empty";
    calendarEl.append(empty);
  }

  for (let day = 1; day <= daysInMonth; day += 1) {
    const cell = document.createElement("div");
    const isToday = today.getFullYear() === year && today.getMonth() === month && today.getDate() === day;
    const attended = attendedDays.has(day);
    cell.className = `calendar-day${attended ? " is-attended" : ""}${isToday ? " is-today" : ""}`;
    cell.textContent = String(day);
    if (attended) {
      cell.title = "Asistencia registrada";
    }
    calendarEl.append(cell);
  }
}

function renderUserAttendance(data) {
  if (!document.querySelector("#user-attendance-view")) return;
  const stats = data.estadisticasAsistencia || {};
  document.querySelector("#stat-days-month").textContent =
    numberFormatter.format(stats.diasDistintosMes || 0);
  document.querySelector("#stat-visits-month").textContent =
    numberFormatter.format(stats.asistenciasMesActual || 0);
  document.querySelector("#stat-visits-total").textContent =
    numberFormatter.format(stats.asistenciasTotales || 0);

  if (stats.ultimaVisita) {
    const lastDate = new Date(stats.ultimaVisita.replace(" ", "T"));
    document.querySelector("#stat-last-visit").textContent = new Intl.DateTimeFormat("es-MX", {
      day: "numeric",
      month: "short",
      hour: "2-digit",
      minute: "2-digit",
    }).format(lastDate);
  } else {
    document.querySelector("#stat-last-visit").textContent = "Sin visitas";
  }

  const asistencias = Array.isArray(data.asistencias) ? data.asistencias : [];
  renderUserAttendanceCalendar(asistencias);

  const tbody = document.querySelector("#user-attendance-body");
  const emptyMsg = document.querySelector("#user-attendance-empty");
  tbody.replaceChildren();
  emptyMsg.hidden = asistencias.length > 0;
  document.querySelector("#user-attendance-total").textContent =
    `${numberFormatter.format(asistencias.length)} entradas`;

  asistencias.forEach((item) => {
    const d = new Date(item.fechaHoraEntrada.replace(" ", "T"));
    const row = document.createElement("tr");
    const dateTd = document.createElement("td");
    const timeTd = document.createElement("td");
    const dayTd = document.createElement("td");

    dateTd.textContent = new Intl.DateTimeFormat("es-MX", { dateStyle: "medium" }).format(d);
    timeTd.textContent = new Intl.DateTimeFormat("es-MX", {
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit",
    }).format(d);
    dayTd.textContent = new Intl.DateTimeFormat("es-MX", { weekday: "long" }).format(d);
    dayTd.className = "text-capitalize";

    row.append(dateTd, timeTd, dayTd);
    tbody.append(row);
  });
  applyListLimit(tbody);
}

async function loadUserPortal() {
  const response = await fetch("../../config/usuario_portal.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();

  if (response.status === 401) {
    window.location.replace("../../index.html");
    return;
  }
  if (!response.ok || !result.ok) {
    throw new Error(result.mensaje || "No se pudo cargar tu portal.");
  }

  userPortalData = result;
  const displayName = result.cliente?.nombreCompleto || result.usuario.nombre || "Socio";
  document.querySelectorAll("[data-user-name]").forEach((el) => {
    el.textContent = displayName;
  });
  const sidebarAvatar = document.querySelector("#user-sidebar-avatar");
  if (sidebarAvatar) {
    sidebarAvatar.textContent = displayName.trim().charAt(0).toUpperCase() || "S";
  }

  renderUserHome(result);
  renderUserProfile(result);
  renderUserMembershipAndPayments(result);
  renderUserAttendance(result);
}

async function loadReceiptPage() {
  const id = new URLSearchParams(window.location.search).get("id");
  if (!id) {
    throw new Error("Falta el folio del comprobante.");
  }
  const response = await fetch(`../../config/comprobante_pago.php?id=${encodeURIComponent(id)}`, {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();
  if (!response.ok || !result.ok || !result.comprobante) {
    throw new Error(result.mensaje || "No se pudo cargar el comprobante.");
  }

  const c = result.comprobante;
  currentReceiptData = c;
  document.querySelector("#rec-folio").textContent = c.folio;
  document.querySelector("#rec-fecha").textContent = formatMembershipDate(c.fechaPago);
  document.querySelector("#rec-socio").textContent = c.socio;
  document.querySelector("#rec-matricula").textContent = c.matricula;
  document.querySelector("#rec-metodo").textContent = c.metodoPago;
  document.querySelector("#rec-referencia").textContent = c.referencia;
  document.querySelector("#rec-registrado").textContent = c.registradoPor;
  document.querySelector("#rec-monto").textContent = `${moneyFormatter.format(c.montoPagado)} MXN`;
}

document.querySelector("#user-payments-body")?.addEventListener("click", async (event) => {
  const btn = event.target.closest("button[data-download-receipt-id]");
  if (!btn) return;
  btn.disabled = true;
  try {
    const response = await fetch(`../../config/comprobante_pago.php?id=${encodeURIComponent(btn.dataset.downloadReceiptId)}`, {
      headers: { Accept: "application/json" },
      cache: "no-store",
    });
    const result = await response.json();
    if (!response.ok || !result.ok || !result.comprobante) {
      throw new Error(result.mensaje || "No se pudo descargar el comprobante.");
    }
    downloadReceiptPdf(result.comprobante);
  } catch (error) {
    setStatusMessage(
      "user-plan-message",
      error instanceof Error ? error.message : "No se pudo descargar el comprobante.",
      "error",
    );
  } finally {
    btn.disabled = false;
  }
});

document.querySelector("#receipt-print-button")?.addEventListener("click", () => {
  window.print();
});

document.querySelector("#receipt-download-pdf")?.addEventListener("click", () => {
  if (currentReceiptData) {
    downloadReceiptPdf(currentReceiptData);
  }
});

document.querySelector("#refresh-qr-button")?.addEventListener("click", () => {
  if (userPortalData?.codigoAcceso) {
    renderUserQr(userPortalData.codigoAcceso, String(Date.now()).slice(-6));
  }
});

document.querySelector("#user-profile-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const btn = document.querySelector("#save-user-profile-btn");
  btn.disabled = true;
  setStatusMessage("user-profile-message", "");

  try {
    const datos = new FormData(event.currentTarget);
    datos.set("accion", "actualizarPerfil");
    const response = await fetch("../../config/usuario_portal.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo actualizar tu perfil.");
    }
    document.querySelector("#profile-photo").value = "";
    setStatusMessage("user-profile-message", result.mensaje, "success");
    await loadUserPortal();
  } catch (error) {
    setStatusMessage(
      "user-profile-message",
      error instanceof Error ? error.message : "No se pudo actualizar tu perfil.",
      "error",
    );
  } finally {
    btn.disabled = false;
  }
});

document.querySelector("#user-security-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const btn = document.querySelector("#save-user-security-btn");
  btn.disabled = true;
  setStatusMessage("user-security-message", "");

  try {
    const datos = new FormData(event.currentTarget);
    datos.set("accion", "actualizarSeguridad");
    const response = await fetch("../../config/usuario_portal.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo actualizar la configuración de seguridad.");
    }
    document.querySelector("#sec-current-password").value = "";
    document.querySelector("#sec-new-password").value = "";
    document.querySelector("#sec-confirm-password").value = "";
    setStatusMessage("user-security-message", result.mensaje, "success");
    await loadUserPortal();
  } catch (error) {
    setStatusMessage(
      "user-security-message",
      error instanceof Error ? error.message : "No se pudo actualizar la seguridad.",
      "error",
    );
  } finally {
    btn.disabled = false;
  }
});

function closePlanModal() {
  const modal = document.querySelector("#plan-action-modal");
  if (modal) modal.hidden = true;
}

document.querySelector("#user-plan-catalog")?.addEventListener("click", (event) => {
  const btn = event.target.closest("button[data-plan-modal-action]");
  if (!btn || !userPortalData) return;

  const plan = (userPortalData.planes || []).find((p) => String(p.idplan) === btn.dataset.planId);
  if (!plan) return;

  const action = btn.dataset.planModalAction;
  const modal = document.querySelector("#plan-action-modal");
  document.querySelector("#modal-plan-id").value = plan.idplan;
  document.querySelector("#modal-plan-action").value = action;
  setStatusMessage("plan-modal-message", "");

  const isRenew = action === "renovarMembresia";
  document.querySelector("#plan-modal-eyebrow").textContent = isRenew ? "Pago en línea" : "Solicitud de cambio";
  document.querySelector("#plan-modal-title").textContent = isRenew
    ? `Renovar: ${plan.nombreplan}`
    : `Solicitar cambio a ${plan.nombreplan}`;
  document.querySelector("#plan-modal-summary").textContent = isRenew
    ? `Monto a pagar: ${moneyFormatter.format(plan.costo)} MXN · Vigencia de ${numberFormatter.format(plan.duracionDias)} días.`
    : `Plan seleccionado: ${plan.nombreplan} (${moneyFormatter.format(plan.costo)} MXN / ${numberFormatter.format(plan.duracionDias)} días).`;

  document.querySelector("#modal-payment-method-wrap").hidden = !isRenew;
  document.querySelector("#modal-comment-wrap").hidden = isRenew;
  document.querySelector("#modal-plan-comment").value = "";
  document.querySelector("#confirm-plan-modal").textContent = isRenew ? "Pagar y activar" : "Enviar solicitud";

  modal.hidden = false;
});

document.querySelector("#close-plan-modal")?.addEventListener("click", closePlanModal);
document.querySelector("#cancel-plan-modal")?.addEventListener("click", closePlanModal);

document.querySelector("#plan-modal-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const submitBtn = document.querySelector("#confirm-plan-modal");
  submitBtn.disabled = true;
  setStatusMessage("plan-modal-message", "");

  try {
    const datos = new FormData(event.currentTarget);
    const response = await fetch("../../config/usuario_portal.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo completar la operación.");
    }

    closePlanModal();
    setStatusMessage("user-plan-message", result.mensaje, "success");
    await loadUserPortal();
  } catch (error) {
    setStatusMessage(
      "plan-modal-message",
      error instanceof Error ? error.message : "No se pudo completar la operación.",
      "error",
    );
  } finally {
    submitBtn.disabled = false;
  }
});

document.querySelector("#cal-prev-month")?.addEventListener("click", () => {
  userCalendarDate = new Date(userCalendarDate.getFullYear(), userCalendarDate.getMonth() - 1, 1);
  renderUserAttendanceCalendar(userPortalData?.asistencias || []);
});

document.querySelector("#cal-next-month")?.addEventListener("click", () => {
  userCalendarDate = new Date(userCalendarDate.getFullYear(), userCalendarDate.getMonth() + 1, 1);
  renderUserAttendanceCalendar(userPortalData?.asistencias || []);
});

let adminNoticeRecords = [];

function resetNoticeForm() {
  const form = document.querySelector("#notice-form");
  if (!form) return;
  form.reset();
  document.querySelector("#notice-id").value = "";
  document.querySelector("#notice-action").value = "crearAviso";
  document.querySelector("#admin-notices-title").textContent = "Publicar aviso para socios";
  document.querySelector("#save-notice-button").textContent = "Publicar aviso";
  document.querySelector("#cancel-notice-edit").hidden = true;
}

function renderAdminNotices() {
  const list = document.querySelector("#admin-notices-list");
  const empty = document.querySelector("#admin-notices-empty");
  if (!list || !empty) return;

  list.replaceChildren();
  empty.hidden = adminNoticeRecords.length > 0;

  const tipoLabels = {
    info: "Informativo",
    alerta: "Aviso importante",
    urgente: "Urgente",
  };

  adminNoticeRecords.forEach((notice) => {
    const li = document.createElement("li");
    const tipoClass = notice.tipo === "urgente" ? "is-urgente" : notice.tipo === "alerta" ? "is-alerta" : "";
    li.className = `notice-item notice-admin-row ${tipoClass}`.trim();

    const content = document.createElement("div");
    const title = document.createElement("strong");
    title.textContent = notice.titulo;
    const msg = document.createElement("p");
    msg.textContent = notice.mensaje;

    const meta = document.createElement("div");
    meta.className = "notice-admin-meta";
    const statusBadge = document.createElement("span");
    const esActivo = Number(notice.activo) === 1;
    statusBadge.className = `member-status ${esActivo ? "is-active" : "is-inactive"}`;
    statusBadge.textContent = esActivo ? "Visible en portal" : "Oculto";

    const typeHint = document.createElement("span");
    typeHint.className = "field-hint";
    typeHint.textContent = `${tipoLabels[notice.tipo] || "Informativo"} · ${notice.fechaPublicacion}`;
    meta.append(statusBadge, typeHint);
    content.append(title, msg, meta);

    const actions = document.createElement("div");
    actions.className = "notice-admin-actions";

    const editBtn = document.createElement("button");
    editBtn.type = "button";
    editBtn.className = "table-action";
    editBtn.dataset.noticeAction = "editar";
    editBtn.dataset.noticeId = notice.idanuncio;
    editBtn.textContent = "Editar";

    const toggleBtn = document.createElement("button");
    toggleBtn.type = "button";
    toggleBtn.className = "table-action";
    toggleBtn.dataset.noticeAction = "toggle";
    toggleBtn.dataset.noticeId = notice.idanuncio;
    toggleBtn.textContent = esActivo ? "Ocultar" : "Mostrar";

    const deleteBtn = document.createElement("button");
    deleteBtn.type = "button";
    deleteBtn.className = "table-action table-action-danger";
    deleteBtn.dataset.noticeAction = "eliminar";
    deleteBtn.dataset.noticeId = notice.idanuncio;
    deleteBtn.textContent = "Eliminar";

    actions.append(editBtn, toggleBtn, deleteBtn);
    li.append(content, actions);
    list.append(li);
  });
  applyListLimit(list);
}

async function loadAdminNotices() {
  const response = await fetch("../../config/avisos.php", {
    headers: { Accept: "application/json" },
    cache: "no-store",
  });
  const result = await response.json();
  if (!response.ok || !result.ok || !Array.isArray(result.avisos)) {
    throw new Error(result.mensaje || "No se pudieron cargar los avisos.");
  }
  adminNoticeRecords = result.avisos;
  renderAdminNotices();
}

document.querySelector("#notice-form")?.addEventListener("submit", async (event) => {
  event.preventDefault();
  const btn = document.querySelector("#save-notice-button");
  btn.disabled = true;
  setStatusMessage("admin-notices-message", "");

  try {
    const datos = new FormData(event.currentTarget);
    const response = await fetch("../../config/avisos.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo guardar el aviso.");
    }
    resetNoticeForm();
    setStatusMessage("admin-notices-message", result.mensaje, "success");
    await loadAdminNotices();
  } catch (error) {
    setStatusMessage(
      "admin-notices-message",
      error instanceof Error ? error.message : "No se pudo guardar el aviso.",
      "error",
    );
  } finally {
    btn.disabled = false;
  }
});

document.querySelector("#cancel-notice-edit")?.addEventListener("click", resetNoticeForm);

document.querySelector("#admin-notices-list")?.addEventListener("click", async (event) => {
  const btn = event.target.closest("button[data-notice-action]");
  if (!btn) return;

  const notice = adminNoticeRecords.find((n) => String(n.idanuncio) === btn.dataset.noticeId);
  if (!notice) return;

  const action = btn.dataset.noticeAction;
  if (action === "editar") {
    document.querySelector("#notice-id").value = notice.idanuncio;
    document.querySelector("#notice-action").value = "editarAviso";
    document.querySelector("#notice-title").value = notice.titulo || "";
    document.querySelector("#notice-type").value = notice.tipo || "info";
    document.querySelector("#notice-body").value = notice.mensaje || "";
    document.querySelector("#admin-notices-title").textContent = "Editar aviso";
    document.querySelector("#save-notice-button").textContent = "Guardar cambios";
    document.querySelector("#cancel-notice-edit").hidden = false;
    document.querySelector("#notice-form").scrollIntoView({ behavior: "smooth", block: "start" });
    return;
  }

  if (action === "eliminar" && !window.confirm(`¿Eliminar el aviso "${notice.titulo}"?`)) {
    return;
  }

  btn.disabled = true;
  try {
    const datos = new FormData();
    datos.set("idanuncio", notice.idanuncio);
    if (action === "toggle") {
      datos.set("accion", "cambiarEstadoAviso");
      datos.set("activo", Number(notice.activo) === 1 ? "0" : "1");
    } else {
      datos.set("accion", "eliminarAviso");
    }

    const response = await fetch("../../config/avisos.php", {
      method: "POST",
      body: datos,
      headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo actualizar el aviso.");
    }
    setStatusMessage("admin-notices-message", result.mensaje, "success");
    await loadAdminNotices();
  } catch (error) {
    setStatusMessage(
      "admin-notices-message",
      error instanceof Error ? error.message : "No se pudo actualizar el aviso.",
      "error",
    );
    btn.disabled = false;
  }
});

document.querySelector("#logout-button").addEventListener("click", async () => {
  const logoutButton = document.querySelector("#logout-button");
  logoutButton.disabled = true;

  try {
    const response = await fetch("../../config/cerrar_sesion.php", {
      method: "POST",
      headers: { Accept: "application/json" },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      throw new Error(result.mensaje || "No se pudo cerrar la sesión.");
    }

    window.location.replace("../../index.html");
  } catch (error) {
    logoutButton.disabled = false;
    dashboardStatus.hidden = false;
    dashboardStatus.textContent = "No se pudo cerrar la sesión. Inténtalo de nuevo.";
    dashboardStatus.dataset.state = "error";
  }
});

function initMobileMenu() {
  const sidebar = document.querySelector(".admin-sidebar");
  const toggleBtn = document.querySelector("#sidebar-toggle");
  const nav = document.querySelector("#sidebar-nav");
  if (!sidebar || !toggleBtn || !nav) return;

  const setMenuOpen = (open) => {
    sidebar.classList.toggle("is-menu-open", open);
    toggleBtn.setAttribute("aria-expanded", String(open));
    toggleBtn.setAttribute(
      "aria-label",
      open ? "Cerrar menú de navegación" : "Abrir menú de navegación",
    );
  };

  toggleBtn.addEventListener("click", () => {
    setMenuOpen(!sidebar.classList.contains("is-menu-open"));
  });

  nav.querySelectorAll("a").forEach((link) => {
    link.addEventListener("click", () => setMenuOpen(false));
  });

  document.addEventListener("click", (event) => {
    if (sidebar.classList.contains("is-menu-open") && !sidebar.contains(event.target)) {
      setMenuOpen(false);
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && sidebar.classList.contains("is-menu-open")) {
      setMenuOpen(false);
      toggleBtn.focus();
    }
  });

  const desktopQuery = window.matchMedia("(min-width: 1230px)");
  desktopQuery.addEventListener("change", (event) => {
    if (event.matches) setMenuOpen(false);
  });
}

initMobileMenu();
loadDashboard();
