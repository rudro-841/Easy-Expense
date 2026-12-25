const totalExpense = document.getElementById("total-expense");
const monthlyTotal = document.getElementById("monthly-total");
const transactionCount = document.getElementById("transaction-count");
const list = document.getElementById("list");
const form = document.getElementById("transaction-form");
const descriptionInput = document.getElementById("text");
const amountInput = document.getElementById("amount");
const dateInput = document.getElementById("date-input");
const monthPicker = document.getElementById("month-picker");
const categoryInput = document.getElementById("category");
const paymentMethodInput = document.getElementById("payment-method");
const notesInput = document.getElementById("expense-notes");
const receiptInput = document.getElementById("expense-receipt");
const dateDisplay = document.getElementById("date-display");
const toast = document.getElementById("toast");
const clearButton = document.getElementById("clear-btn");
const timeFilter = document.getElementById("time-filter");
const noChartData = document.getElementById("no-chart-data");
const expenseCard = document.getElementById("expense-card");
const budgetCard = document.getElementById("budget-card");
const recurringCard = document.getElementById("recurring-card");
const categoryCard = document.getElementById("category-card");
const familyTab = document.getElementById("family-tab");
const selfTab = document.getElementById("self-tab");
const familyWorkspace = document.getElementById("family-workspace");
const familyPicker = document.getElementById("family-picker");
const familyEmpty = document.getElementById("family-empty");
const familyPanel = document.getElementById("family-panel");
const familyDetails = document.getElementById("family-details");
const expenseSearch = document.getElementById("expense-search");
const categoryFilter = document.getElementById("expense-category-filter");
const paymentMethodFilter = document.getElementById("expense-payment-filter");
const personFilter = document.getElementById("expense-person-filter");
const dateFromFilter = document.getElementById("expense-date-from");
const dateToFilter = document.getElementById("expense-date-to");
const reportTable = document.getElementById("report-table");
const monthlyComparison = document.getElementById("monthly-comparison");

function toLocalDateString(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
}

function parseLocalDate(value) {
  const [year, month, day] = value.split("-").map(Number);
  return new Date(year, month - 1, day);
}

const today = new Date();
const todayString = toLocalDateString(today);
dateInput.value = todayString;
monthPicker.value = `${today.getFullYear()}-${String(
  today.getMonth() + 1
).padStart(2, "0")}`;
dateDisplay.textContent = today.toLocaleDateString(undefined, {
  weekday: "long",
  year: "numeric",
  month: "long",
  day: "numeric",
});

let scope = "self";
let families = [];
let selectedFamilyId = null;
let transactions = [];
let chart;
let trendChart;
let toastTimeout;
let currencyCode = "USD";

function formatCurrency(amount) {
  return new Intl.NumberFormat(undefined, {
    style: "currency",
    currency: currencyCode,
  }).format(Math.abs(amount));
}

function updateCurrencyDisplay() {
  const symbol = new Intl.NumberFormat(undefined, {
    style: "currency",
    currency: currencyCode,
  })
    .formatToParts(0)
    .find((part) => part.type === "currency")?.value;
  document.getElementById("currency-symbol").textContent = symbol || currencyCode;
}

function setCurrencyCode(code) {
  currencyCode = code;
  updateCurrencyDisplay();
  renderTransactions();
}

function activeFamilyId() {
  return scope === "family" ? selectedFamilyId : null;
}

function updateExpenseFormState() {
  const canAddExpense = scope !== "family" || selectedFamilyId !== null;
  expenseCard.hidden = !canAddExpense;
  budgetCard.hidden = !canAddExpense;
  recurringCard.hidden = !canAddExpense;
  categoryCard.hidden = !canAddExpense;
  form.querySelectorAll("input, select, button").forEach((control) => {
    control.disabled = !canAddExpense;
  });
  clearButton.disabled = !canAddExpense || transactions.length === 0;
}

async function requestJson(endpoint, options = {}) {
  const method = options.method || "GET";
  const headers = {
    Accept: "application/json",
    "Content-Type": "application/json",
    ...options.headers,
  };
  if (method !== "GET") {
    headers["X-CSRF-Token"] = document.querySelector(
      'meta[name="csrf-token"]'
    ).content;
  }

  const response = await fetch(endpoint, { ...options, headers });
  const result = await response.json();
  if (!response.ok) {
    throw new Error(result.error || "Something went wrong. Please try again.");
  }
  return result;
}

function showToast(message) {
  toast.textContent = message;
  toast.classList.add("is-visible");
  clearTimeout(toastTimeout);
  toastTimeout = setTimeout(() => toast.classList.remove("is-visible"), 3200);
}

function setFamilyView() {
  const hasFamilies = families.length > 0;
  const selectedFamily = families.find(
    (family) => family.id === selectedFamilyId
  );

  familyWorkspace.hidden = scope !== "family";
  familyEmpty.hidden = scope !== "family" || hasFamilies;
  familyPicker.hidden = !hasFamilies;
  familyDetails.hidden = scope !== "family" || !selectedFamily;
  familyPicker.replaceChildren();

  families.forEach((family) => {
    const option = document.createElement("option");
    option.value = String(family.id);
    option.textContent = family.name;
    option.selected = family.id === selectedFamilyId;
    familyPicker.appendChild(option);
  });

  if (selectedFamily) {
    document.getElementById("family-space-caption").textContent =
      `${selectedFamily.name} · ${selectedFamily.member_count} ${selectedFamily.member_count === 1 ? "member" : "members"}`;
  } else {
    document.getElementById("family-space-caption").textContent =
      "Share spending with the people you choose.";
  }
}

function setScope(nextScope) {
  scope = nextScope;
  const isFamily = scope === "family";
  selfTab.classList.toggle("is-active", !isFamily);
  selfTab.setAttribute("aria-selected", String(!isFamily));
  familyTab.classList.toggle("is-active", isFamily);
  familyTab.setAttribute("aria-selected", String(isFamily));
  document.getElementById("scope-description").textContent = isFamily
    ? "A shared view of the expenses your family chooses to add."
    : "Your personal spending, organized in one calm place.";

  setFamilyView();
  if (isFamily && selectedFamilyId !== null) {
    loadFamilyDetails(selectedFamilyId).catch((error) =>
      showToast(error.message)
    );
  }
  updateExpenseFormState();
  loadTransactions().catch((error) => showToast(error.message));
  window.easyExpenseFeatures?.scopeChanged().catch((error) =>
    showToast(error.message)
  );
}

function updateValues() {
  const total = transactions.reduce(
    (sum, transaction) => sum + transaction.amount,
    0
  );
  totalExpense.textContent = formatCurrency(total);
  transactionCount.textContent = String(transactions.length);

  const [year, month] = monthPicker.value.split("-").map(Number);
  const monthlyAmount = transactions
    .filter((transaction) => {
      const date = parseLocalDate(transaction.date);
      return date.getFullYear() === year && date.getMonth() + 1 === month;
    })
    .reduce((sum, transaction) => sum + transaction.amount, 0);
  monthlyTotal.textContent = formatCurrency(monthlyAmount);
  clearButton.disabled =
    (scope === "family" && selectedFamilyId === null) || !transactions.length;
  updateReport();
  updateInsights();
}

function categoryIcon(category) {
  const icons = {
    Food: "fa-utensils",
    Transport: "fa-car",
    Shopping: "fa-bag-shopping",
    Entertainment: "fa-film",
    Bills: "fa-file-invoice",
    Other: "fa-ellipsis",
  };
  return icons[category] || icons.Other;
}

function addTransactionDOM(transaction) {
  const item = document.createElement("div");
  item.className = "expense-item";

  const main = document.createElement("div");
  main.className = "expense-item-main";
  const left = document.createElement("div");
  left.className = "expense-item-left";
  const icon = document.createElement("span");
  icon.className = "expense-category-icon";
  icon.innerHTML = `<i class="fas ${categoryIcon(transaction.category)}"></i>`;
  const details = document.createElement("div");
  details.style.minWidth = "0";

  const description = document.createElement("div");
  description.className = "expense-description";
  description.textContent = transaction.text;
  const meta = document.createElement("div");
  meta.className = "expense-meta";
  const date = parseLocalDate(transaction.date).toLocaleDateString(undefined, {
    month: "short",
    day: "numeric",
    year: "numeric",
  });
  meta.textContent =
    scope === "family" && transaction.added_by
      ? `${transaction.added_by} · ${transaction.category} · ${transaction.payment_method} · ${date}`
      : `${transaction.category} · ${transaction.payment_method} · ${date}`;
  details.append(description, meta);
  if (transaction.notes) {
    const notes = document.createElement("div");
    notes.className = "expense-note";
    notes.textContent = transaction.notes;
    details.appendChild(notes);
  }
  left.append(icon, details);
  main.appendChild(left);

  const actions = document.createElement("div");
  actions.className = "expense-item-actions";
  const value = document.createElement("span");
  value.className = "expense-amount";
  value.textContent = `-${formatCurrency(transaction.amount)}`;
  actions.appendChild(value);

  if (transaction.has_receipt) {
    const receiptLink = document.createElement("a");
    const receiptParams = new URLSearchParams({
      expense_id: String(transaction.id),
    });
    if (activeFamilyId() !== null) {
      receiptParams.set("family_id", String(activeFamilyId()));
    }
    receiptLink.href = `receipt.php?${receiptParams}`;
    receiptLink.target = "_blank";
    receiptLink.rel = "noopener noreferrer";
    receiptLink.className = "expense-action";
    receiptLink.textContent = "Receipt";
    actions.appendChild(receiptLink);
  }

  if (scope === "family" && (transaction.can_delete || transaction.has_split)) {
    const splitButton = document.createElement("button");
    splitButton.type = "button";
    splitButton.className = "expense-action";
    splitButton.textContent = transaction.has_split
      ? transaction.can_delete
        ? "Manage split"
        : "View split"
      : "Split bill";
    splitButton.addEventListener("click", () =>
      window.easyExpenseFeatures?.openSplit(transaction)
    );
    actions.appendChild(splitButton);
  }

  if (transaction.can_delete) {
    const receiptButton = document.createElement("button");
    receiptButton.type = "button";
    receiptButton.className = "expense-action";
    receiptButton.textContent = transaction.has_receipt ? "Replace" : "Add receipt";
    const fileInput = document.createElement("input");
    fileInput.type = "file";
    fileInput.accept = "image/jpeg,image/png,image/webp";
    fileInput.hidden = true;
    fileInput.addEventListener("change", async () => {
      const file = fileInput.files[0];
      if (!file) return;
      try {
        await uploadReceipt(transaction.id, file);
        await loadTransactions();
        showToast("Receipt saved.");
      } catch (error) {
        showToast(error.message);
      }
    });
    receiptButton.addEventListener("click", () => fileInput.click());
    actions.append(receiptButton, fileInput);
  }

  if (scope === "self" || transaction.can_delete) {
    const deleteButton = document.createElement("button");
    deleteButton.type = "button";
    deleteButton.className = "delete-expense";
    deleteButton.setAttribute("aria-label", `Delete ${transaction.text}`);
    deleteButton.innerHTML = '<i class="fas fa-trash-alt"></i>';
    deleteButton.addEventListener("click", () =>
      removeTransaction(transaction.id)
    );
    actions.appendChild(deleteButton);
  }

  item.append(main, actions);
  list.appendChild(item);
}

function updateChart() {
  const context = document.getElementById("expenseChart").getContext("2d");
  const mode = timeFilter.value;
  const now = new Date();
  now.setHours(23, 59, 59, 999);
  let filtered = transactions;

  if (mode === "specific") {
    const [year, month] = monthPicker.value.split("-").map(Number);
    filtered = transactions.filter((transaction) => {
      const date = parseLocalDate(transaction.date);
      return date.getFullYear() === year && date.getMonth() + 1 === month;
    });
  } else if (mode !== "all") {
    const cutoff = new Date();
    cutoff.setHours(0, 0, 0, 0);
    if (mode === "weekly") cutoff.setDate(now.getDate() - 7);
    else if (mode === "monthly") cutoff.setDate(now.getDate() - 30);

    filtered = transactions.filter((transaction) => {
      const date = parseLocalDate(transaction.date);
      return date >= cutoff && date <= now;
    });
  }

  const categories = [...new Set(filtered.map((item) => item.category))];
  const amounts = categories.map((category) =>
    filtered
      .filter((item) => item.category === category)
      .reduce((sum, item) => sum + Math.abs(item.amount), 0)
  );

  if (chart) chart.destroy();
  if (amounts.length === 0) {
    noChartData.classList.remove("hidden");
    return;
  }
  noChartData.classList.add("hidden");

  chart = new Chart(context, {
    type: "doughnut",
    data: {
      labels: categories,
      datasets: [
        {
          data: amounts,
          backgroundColor: [
            "#5869d8",
            "#41a884",
            "#e26780",
            "#e6a84b",
            "#9274dc",
            "#60a6bf",
          ],
          borderWidth: 0,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: "70%",
      plugins: {
        legend: {
          position: "bottom",
          labels: {
            usePointStyle: true,
            boxWidth: 7,
            boxHeight: 7,
            font: { family: "DM Sans", size: 10 },
            padding: 17,
          },
        },
      },
    },
  });
}

function renderTransactions() {
  list.replaceChildren();
  updatePeopleFilter();
  const visibleTransactions = filteredTransactions();
  if (visibleTransactions.length === 0) {
    list.innerHTML =
      transactions.length === 0
        ? '<div class="list-empty"><span><i class="fas fa-receipt"></i></span><p>No expenses yet</p><small>New entries will appear here.</small></div>'
        : '<div class="list-empty"><span><i class="fas fa-filter"></i></span><p>No matching expenses</p><small>Try changing the search or filters.</small></div>';
  } else {
    visibleTransactions.forEach(addTransactionDOM);
  }

  updateValues();
  updateChart();
  window.easyExpenseFeatures?.transactionsChanged();
}

function updatePeopleFilter() {
  const selectedPerson = personFilter.value;
  const names = [...new Set(transactions.map((item) => item.added_by).filter(Boolean))].sort();
  personFilter.replaceChildren();
  const allPeople = document.createElement("option");
  allPeople.value = "";
  allPeople.textContent = "All people";
  personFilter.appendChild(allPeople);
  names.forEach((name) => {
    const option = document.createElement("option");
    option.value = name;
    option.textContent = name;
    personFilter.appendChild(option);
  });
  personFilter.value = names.includes(selectedPerson) ? selectedPerson : "";
}

function filteredTransactions() {
  const search = expenseSearch.value.trim().toLocaleLowerCase();
  const category = categoryFilter.value;
  const paymentMethod = paymentMethodFilter.value;
  const person = personFilter.value;
  const from = dateFromFilter.value;
  const to = dateToFilter.value;
  return transactions.filter((transaction) => {
    const matchesSearch =
      !search ||
      transaction.text.toLocaleLowerCase().includes(search) ||
      transaction.category.toLocaleLowerCase().includes(search) ||
      (transaction.notes || "").toLocaleLowerCase().includes(search);
    return (
      matchesSearch &&
      (!category || transaction.category === category) &&
      (!paymentMethod || transaction.payment_method === paymentMethod) &&
      (!person || transaction.added_by === person) &&
      (!from || transaction.date >= from) &&
      (!to || transaction.date <= to)
    );
  });
}

function updateReport() {
  if (!reportTable || !monthPicker.value) return;
  const [year, month] = monthPicker.value.split("-").map(Number);
  const monthExpenses = transactions.filter((transaction) => {
    const date = parseLocalDate(transaction.date);
    return date.getFullYear() === year && date.getMonth() + 1 === month;
  });
  const categoryTotals = new Map();
  monthExpenses.forEach((transaction) => {
    categoryTotals.set(
      transaction.category,
      (categoryTotals.get(transaction.category) || 0) +
        Math.abs(transaction.amount)
    );
  });

  reportTable.replaceChildren();
  if (categoryTotals.size === 0) {
    const row = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 2;
    cell.textContent = "No expenses recorded for this month.";
    row.appendChild(cell);
    reportTable.appendChild(row);
  } else {
    [...categoryTotals.entries()]
      .sort((a, b) => b[1] - a[1])
      .forEach(([category, amount]) => {
        const row = document.createElement("tr");
        const categoryCell = document.createElement("td");
        const amountCell = document.createElement("td");
        categoryCell.textContent = category;
        amountCell.textContent = formatCurrency(amount);
        row.append(categoryCell, amountCell);
        reportTable.appendChild(row);
      });
  }

  const previousMonth = new Date(year, month - 2, 1);
  const previousTotal = transactions
    .filter((transaction) => {
      const date = parseLocalDate(transaction.date);
      return (
        date.getFullYear() === previousMonth.getFullYear() &&
        date.getMonth() === previousMonth.getMonth()
      );
    })
    .reduce((sum, transaction) => sum + Math.abs(transaction.amount), 0);
  const currentTotal = monthExpenses.reduce(
    (sum, transaction) => sum + Math.abs(transaction.amount),
    0
  );

  if (previousTotal === 0) {
    monthlyComparison.textContent =
      currentTotal === 0 ? "No spending this month" : "No previous-month data";
  } else {
    const change = ((currentTotal - previousTotal) / previousTotal) * 100;
    monthlyComparison.textContent =
      change === 0
        ? "Same as last month"
        : `${Math.abs(change).toFixed(0)}% ${
            change > 0 ? "more" : "less"
          } than last month`;
  }
}

function updateInsights() {
  const [selectedYear, selectedMonth] = monthPicker.value.split("-").map(Number);
  const months = Array.from({ length: 6 }, (_, index) => {
    const date = new Date(selectedYear, selectedMonth - 6 + index, 1);
    const key = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`;
    const amount = transactions
      .filter((transaction) => transaction.date.startsWith(key))
      .reduce((sum, transaction) => sum + Math.abs(transaction.amount), 0);
    return {
      date,
      label: date.toLocaleDateString(undefined, { month: "short", year: "2-digit" }),
      amount,
    };
  });
  const average = months.reduce((sum, month) => sum + month.amount, 0) / months.length;
  document.getElementById("insight-average").textContent = formatCurrency(average);

  const categoryTotals = new Map();
  transactions
    .filter((transaction) => transaction.date.startsWith(monthPicker.value))
    .forEach((transaction) => {
      categoryTotals.set(
        transaction.category,
        (categoryTotals.get(transaction.category) || 0) +
          Math.abs(transaction.amount)
      );
    });
  const topCategory = [...categoryTotals.entries()].sort((a, b) => b[1] - a[1])[0];
  document.getElementById("insight-category").textContent = topCategory
    ? `${topCategory[0]} · ${formatCurrency(topCategory[1])}`
    : "No spending yet";

  const previousDate = new Date(selectedYear, selectedMonth - 2, 1);
  const currentTotal = months[5].amount;
  const previousTotal = months[4].amount;
  const changeElement = document.getElementById("insight-change");
  if (previousTotal === 0) {
    changeElement.textContent = currentTotal === 0 ? "No change" : "New spending";
  } else {
    const change = ((currentTotal - previousTotal) / previousTotal) * 100;
    changeElement.textContent = `${change > 0 ? "+" : ""}${change.toFixed(0)}% vs ${previousDate.toLocaleDateString(undefined, { month: "short" })}`;
  }

  const canvas = document.getElementById("spendingTrend");
  const empty = document.getElementById("no-trend-data");
  if (trendChart) {
    trendChart.destroy();
    trendChart = null;
  }
  if (!months.some((month) => month.amount > 0) || typeof Chart === "undefined") {
    empty.classList.remove("hidden");
    return;
  }
  empty.classList.add("hidden");
  trendChart = new Chart(canvas.getContext("2d"), {
    type: "line",
    data: {
      labels: months.map((month) => month.label),
      datasets: [{
        data: months.map((month) => month.amount),
        borderColor: "#5869d8",
        backgroundColor: "rgba(88, 105, 216, 0.12)",
        fill: true,
        tension: 0.35,
        pointRadius: 3,
        pointBackgroundColor: "#5869d8",
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: "#8993a7", font: { size: 10 } } },
        y: { beginAtZero: true, grid: { color: "#eff1f5" }, ticks: { color: "#8993a7", font: { size: 10 } } },
      },
    },
  });
}

function csvCell(value) {
  const text = String(value);
  return `"${(/^[=+\-@]/.test(text) ? `'${text}` : text).replaceAll('"', '""')}"`;
}

function downloadCsv() {
  const rows = [
    ["Description", "Amount", "Currency", "Category", "Payment method", "Notes", "Added by", "Date"],
    ...filteredTransactions().map((transaction) => [
      transaction.text,
      Math.abs(transaction.amount).toFixed(2),
      currencyCode,
      transaction.category,
      transaction.payment_method,
      transaction.notes || "",
      transaction.added_by,
      transaction.date,
    ]),
  ];
  const csv = rows.map((row) => row.map(csvCell).join(",")).join("\r\n");
  const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = `easyexpense-${scope}-${todayString}.csv`;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
  showToast("Filtered expenses exported as CSV.");
}

async function loadTransactions() {
  if (scope === "family" && selectedFamilyId === null) {
    transactions = [];
    renderTransactions();
    return;
  }

  const familyId = activeFamilyId();
  const endpoint =
    familyId === null
      ? "expenses.php"
      : `expenses.php?family_id=${encodeURIComponent(familyId)}`;
  const result = await requestJson(endpoint);
  transactions = result.expenses;
  renderTransactions();
}

async function loadFamilies(preferredId = selectedFamilyId) {
  const result = await requestJson("families.php");
  families = result.families;

  if (families.some((family) => family.id === preferredId)) {
    selectedFamilyId = preferredId;
  } else {
    selectedFamilyId = families.length ? families[0].id : null;
  }
  setFamilyView();
  updateExpenseFormState();

  if (scope === "family") {
    if (selectedFamilyId !== null) await loadFamilyDetails(selectedFamilyId);
    await loadTransactions();
  }
}

async function loadFamilyDetails(familyId) {
  const result = await requestJson(`families.php?id=${encodeURIComponent(familyId)}`);
  const family = result.family;
  document.getElementById("family-invite-code").textContent =
    family.invite_code;
  document.getElementById("member-count").textContent =
    `${family.members.length} ${family.members.length === 1 ? "person" : "people"}`;

  const memberList = document.getElementById("family-members");
  memberList.replaceChildren();
  family.members.forEach((member) => {
    const item = document.createElement("li");
    const avatar = document.createElement("span");
    avatar.className = "member-avatar";
    avatar.textContent = member.name.trim().charAt(0).toUpperCase();
    const name = document.createElement("span");
    name.textContent = member.name;
    const role = document.createElement("span");
    role.className = "member-role";
    role.textContent = member.role;
    item.append(avatar, name, role);
    if (family.role === "owner" && member.role === "member") {
      const removeButton = document.createElement("button");
      removeButton.type = "button";
      removeButton.className = "member-remove";
      removeButton.textContent = "Remove";
      removeButton.addEventListener("click", async () => {
        if (!confirm(`Remove ${member.name} from this family?`)) return;
        try {
          await requestJson("families.php", {
            method: "POST",
            body: JSON.stringify({
              action: "remove-member",
              family_id: familyId,
              member_id: member.id,
            }),
          });
          await loadFamilies(familyId);
          await loadFamilyDetails(familyId);
          showToast(`${member.name} was removed from the family.`);
        } catch (error) {
          showToast(error.message);
        }
      });
      item.appendChild(removeButton);
    }
    memberList.appendChild(item);
  });

  const isOwner = family.role === "owner";
  document.getElementById("leave-family").hidden = isOwner;
  document.getElementById("delete-family").hidden = !isOwner;
  document.getElementById("rotate-invite-code").hidden = !isOwner;
  document.getElementById("owner-note").hidden = !isOwner;
}

async function submitFamilyAction(action, data) {
  const result = await requestJson("families.php", {
    method: "POST",
    body: JSON.stringify({ action, ...data }),
  });
  await loadFamilies(result.family.id);
  setScope("family");
  familyPanel.hidden = true;
  showToast(action === "create" ? "Family space created" : "You joined the family");
}

async function addTransaction(event) {
  event.preventDefault();
  const description = descriptionInput.value.trim();
  const amount = Number(amountInput.value);
  const receiptFile = receiptInput.files[0] || null;

  if (!description || !amountInput.value || !dateInput.value) {
    showToast("Fill in the description, amount, and date.");
    return;
  }
  if (!Number.isFinite(amount) || amount <= 0) {
    showToast("Enter an amount greater than zero.");
    return;
  }

  try {
    const result = await requestJson("expenses.php", {
      method: "POST",
      body: JSON.stringify({
        text: description,
        amount,
        category: categoryInput.value,
        payment_method: paymentMethodInput.value,
        notes: notesInput.value.trim(),
        date: dateInput.value,
        family_id: activeFamilyId(),
      }),
    });
    transactions.unshift(result.expense);
    transactions.sort(
      (a, b) => b.date.localeCompare(a.date) || b.id - a.id
    );
    renderTransactions();
    form.reset();
    dateInput.value = todayString;
    if (receiptFile) {
      try {
        await uploadReceipt(result.expense.id, receiptFile);
        await loadTransactions();
        showToast("Expense and receipt added.");
      } catch (error) {
        showToast(`Expense added, but the receipt could not be saved: ${error.message}`);
      }
    } else {
      showToast("Expense added.");
    }
  } catch (error) {
    showToast(error.message);
  }
}

async function uploadReceipt(expenseId, file) {
  if (file.size > 5 * 1024 * 1024) {
    throw new Error("Receipt images must be smaller than 5 MB.");
  }
  const formData = new FormData();
  formData.append("expense_id", String(expenseId));
  formData.append("receipt", file);
  const familyId = activeFamilyId();
  if (familyId !== null) formData.append("family_id", String(familyId));

  const response = await fetch("receipt.php", {
    method: "POST",
    headers: {
      Accept: "application/json",
      "X-CSRF-Token": document.querySelector('meta[name="csrf-token"]').content,
    },
    body: formData,
  });
  const result = await response.json();
  if (!response.ok) {
    throw new Error(result.error || "Unable to save this receipt.");
  }
  return result;
}

async function removeTransaction(id) {
  const familyId = activeFamilyId();
  const params = new URLSearchParams();
  params.set("id", id);
  if (familyId !== null) params.set("family_id", familyId);

  try {
    await requestJson(`expenses.php?${params}`, { method: "DELETE" });
    transactions = transactions.filter((transaction) => transaction.id !== id);
    renderTransactions();
    showToast("Expense removed.");
  } catch (error) {
    showToast(error.message);
  }
}

selfTab.addEventListener("click", () => setScope("self"));
familyTab.addEventListener("click", () => setScope("family"));
expenseSearch.addEventListener("input", renderTransactions);
categoryFilter.addEventListener("change", renderTransactions);
paymentMethodFilter.addEventListener("change", renderTransactions);
personFilter.addEventListener("change", renderTransactions);
dateFromFilter.addEventListener("change", renderTransactions);
dateToFilter.addEventListener("change", renderTransactions);
document.getElementById("download-csv").addEventListener("click", downloadCsv);

familyPicker.addEventListener("change", async () => {
  selectedFamilyId = Number(familyPicker.value);
  setFamilyView();
  try {
    await loadFamilyDetails(selectedFamilyId);
    await loadTransactions();
    await window.easyExpenseFeatures?.scopeChanged();
  } catch (error) {
    showToast(error.message);
  }
});

document.getElementById("manage-family").addEventListener("click", () => {
  familyPanel.hidden = !familyPanel.hidden;
});
document.getElementById("close-family-panel").addEventListener("click", () => {
  familyPanel.hidden = true;
});

document
  .getElementById("create-family-form")
  .addEventListener("submit", async (event) => {
    event.preventDefault();
    const familyForm = event.currentTarget;
    const name = document.getElementById("family-name").value.trim();
    try {
      await submitFamilyAction("create", { name });
      familyForm.reset();
    } catch (error) {
      showToast(error.message);
    }
  });

document
  .getElementById("join-family-form")
  .addEventListener("submit", async (event) => {
    event.preventDefault();
    const joinForm = event.currentTarget;
    const inviteCode = document
      .getElementById("invite-code")
      .value.trim()
      .toUpperCase();
    try {
      await submitFamilyAction("join", { invite_code: inviteCode });
      joinForm.reset();
    } catch (error) {
      showToast(error.message);
    }
  });

document.getElementById("copy-invite-code").addEventListener("click", async () => {
  const inviteCode = document.getElementById("family-invite-code").textContent;
  try {
    await navigator.clipboard.writeText(inviteCode);
    showToast("Invite code copied.");
  } catch {
    showToast(`Invite code: ${inviteCode}`);
  }
});

document.getElementById("leave-family").addEventListener("click", async () => {
  if (!selectedFamilyId || !confirm("Leave this family space?")) return;
  try {
    await requestJson(`families.php?id=${selectedFamilyId}`, {
      method: "DELETE",
    });
    await loadFamilies();
    showToast("You left the family space.");
  } catch (error) {
    showToast(error.message);
  }
});

document.getElementById("delete-family").addEventListener("click", async () => {
  if (!selectedFamilyId) return;
  const family = families.find((item) => item.id === selectedFamilyId);
  if (
    !family ||
    !confirm(
      `Delete "${family.name}" and all shared expenses? This cannot be undone.`
    )
  ) {
    return;
  }

  try {
    await requestJson(
      `families.php?id=${selectedFamilyId}&delete=1`,
      { method: "DELETE" }
    );
    familyPanel.hidden = true;
    await loadFamilies();
    showToast("Family space and its shared expenses were deleted.");
  } catch (error) {
    showToast(error.message);
  }
});

form.addEventListener("submit", addTransaction);
clearButton.addEventListener("click", async () => {
  if (transactions.length === 0) return;
  const message =
    scope === "family"
      ? "Clear your expenses from this family space? Other members’ entries will stay."
      : "Clear all your personal expenses?";
  if (!confirm(message)) return;

  const familyId = activeFamilyId();
  const endpoint =
    familyId === null
      ? "expenses.php"
      : `expenses.php?family_id=${encodeURIComponent(familyId)}`;
  try {
    await requestJson(endpoint, { method: "DELETE" });
    transactions = [];
    renderTransactions();
    showToast("Your expenses were cleared.");
  } catch (error) {
    showToast(error.message);
  }
});

monthPicker.addEventListener("change", () => {
  updateValues();
  if (timeFilter.value === "specific") updateChart();
  window.easyExpenseFeatures?.monthChanged();
});
timeFilter.addEventListener("change", updateChart);

window.easyExpenseContext = {
  activeFamilyId,
  formatCurrency,
  loadFamilyDetails,
  loadFamilies,
  loadTransactions,
  requestJson,
  setCurrencyCode,
  showToast,
  getScope: () => scope,
  getTransactions: () => transactions,
};

loadFamilies()
  .then(async () => {
    if (window.easyExpenseFeatures) {
      await window.easyExpenseFeatures.initialize();
    } else {
      await loadTransactions();
    }
  })
  .catch((error) => showToast(error.message));
