(() => {
  const monthPicker = document.getElementById("month-picker");
  const budgetForm = document.getElementById("budget-form");
  const budgetList = document.getElementById("budget-list");
  const recurringForm = document.getElementById("recurring-form");
  const recurringList = document.getElementById("recurring-list");
  const categoryForm = document.getElementById("category-form");
  const categoryList = document.getElementById("category-list");
  const categoryCard = document.getElementById("category-card");
  const alertCard = document.getElementById("alert-card");
  const alertList = document.getElementById("alert-list");
  const settlementCard = document.getElementById("settlement-card");
  const settlementList = document.getElementById("settlement-list");
  const settingsPanel = document.getElementById("settings-panel");
  const toast = (message) => window.easyExpenseContext.showToast(message);

  let budgets = [];
  let recurringItems = [];
  let customCategories = [];
  let profile;

  function currentFamilyId() {
    return window.easyExpenseContext.activeFamilyId();
  }

  function scopeQuery(month) {
    const params = new URLSearchParams();
    if (month) params.set("month", month);
    const familyId = currentFamilyId();
    if (familyId !== null) params.set("family_id", familyId);
    return params.toString();
  }

  function familyParams() {
    const params = new URLSearchParams();
    const familyId = currentFamilyId();
    if (familyId !== null) params.set("family_id", familyId);
    return params;
  }

  const defaultCategories = [
    ["Food", "Food & dining"],
    ["Transport", "Transport"],
    ["Shopping", "Shopping"],
    ["Entertainment", "Entertainment"],
    ["Bills", "Bills & utilities"],
    ["Other", "Other"],
  ];

  function updateCategoryOptions() {
    const options = [...defaultCategories, ...customCategories.map((item) => [item.name, item.name])];
    [
      ["category", null],
      ["recurring-category", null],
      ["budget-category", ["Overall", "Overall"]],
      ["expense-category-filter", ["", "All categories"]],
    ].forEach(([id, extra]) => {
      const select = document.getElementById(id);
      if (!select) return;
      const selected = select.value;
      const entries = extra ? [extra, ...options] : options;
      select.replaceChildren();
      entries.forEach(([value, label]) => {
        const option = document.createElement("option");
        option.value = value;
        option.textContent = label;
        select.appendChild(option);
      });
      select.value = entries.some(([value]) => value === selected)
        ? selected
        : entries[0][0];
    });
  }

  async function loadCategories() {
    const result = await window.easyExpenseContext.requestJson(
      `categories.php?${familyParams()}`
    );
    customCategories = result.categories;
    updateCategoryOptions();
    renderCategories();
  }

  function renderCategories() {
    categoryList.replaceChildren();
    if (customCategories.length === 0) {
      const empty = document.createElement("p");
      empty.className = "feature-intro";
      empty.textContent = "No custom categories yet.";
      categoryList.appendChild(empty);
      return;
    }
    customCategories.forEach((category) => {
      const row = document.createElement("div");
      row.className = "category-item";
      const name = document.createElement("span");
      name.textContent = category.name;
      row.appendChild(name);
      if (category.can_delete) {
        const remove = document.createElement("button");
        remove.type = "button";
        remove.className = "feature-delete";
        remove.textContent = "Remove";
        remove.addEventListener("click", () => deleteCategory(category.id));
        row.appendChild(remove);
      }
      categoryList.appendChild(row);
    });
  }

  async function deleteCategory(id) {
    const params = familyParams();
    params.set("id", String(id));
    try {
      await window.easyExpenseContext.requestJson(`categories.php?${params}`, {
        method: "DELETE",
      });
      await loadCategories();
      toast("Custom category removed.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function saveCategory(event) {
    event.preventDefault();
    try {
      await window.easyExpenseContext.requestJson("categories.php", {
        method: "POST",
        body: JSON.stringify({
          name: document.getElementById("new-category").value.trim(),
          family_id: currentFamilyId(),
        }),
      });
      categoryForm.reset();
      await loadCategories();
      toast("Custom category added.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function loadProfile() {
    const result = await window.easyExpenseContext.requestJson("account.php");
    profile = result.profile;
    document.getElementById("setting-name").value = profile.name;
    document.getElementById("setting-email").value = profile.email;
    document.getElementById("setting-currency").value = profile.currency;
    window.easyExpenseContext.setCurrencyCode(profile.currency);
  }

  async function loadBudgets() {
    const result = await window.easyExpenseContext.requestJson(
      `budgets.php?${scopeQuery(monthPicker.value)}`
    );
    budgets = result.budgets;
    renderBudgets();
  }

  function renderBudgets() {
    budgetList.replaceChildren();
    if (budgets.length === 0) {
      const empty = document.createElement("p");
      empty.className = "feature-intro";
      empty.textContent = "No budgets set for this month yet.";
      budgetList.appendChild(empty);
      return;
    }

    const [year, month] = monthPicker.value.split("-").map(Number);
    const monthExpenses = window.easyExpenseContext
      .getTransactions()
      .filter((expense) => {
        const date = new Date(`${expense.date}T00:00:00`);
        return date.getFullYear() === year && date.getMonth() + 1 === month;
      });

    budgets.forEach((budget) => {
      const spent = monthExpenses
        .filter(
          (expense) =>
            budget.category === "Overall" || expense.category === budget.category
        )
        .reduce((sum, expense) => sum + Math.abs(expense.amount), 0);
      const ratio = spent / budget.amount;
      const row = document.createElement("div");
      row.className = "budget-item";

      const heading = document.createElement("div");
      heading.className = "budget-item-heading";
      const title = document.createElement("strong");
      title.textContent = budget.category === "Overall" ? "Overall" : budget.category;
      const value = document.createElement("span");
      value.textContent = `${window.easyExpenseContext.formatCurrency(spent)} / ${window.easyExpenseContext.formatCurrency(budget.amount)}`;
      heading.append(title, value);

      const progress = document.createElement("div");
      progress.className = "budget-progress";
      if (ratio >= 1) progress.classList.add("is-over");
      else if (ratio >= 0.8) progress.classList.add("is-near");
      progress.setAttribute("role", "progressbar");
      progress.setAttribute("aria-label", `${budget.category} budget usage`);
      progress.setAttribute("aria-valuemin", "0");
      progress.setAttribute("aria-valuemax", "100");
      progress.setAttribute("aria-valuenow", String(Math.min(100, Math.round(ratio * 100))));
      const fill = document.createElement("span");
      fill.style.width = `${Math.min(100, ratio * 100)}%`;
      progress.appendChild(fill);

      const footer = document.createElement("div");
      footer.className = "budget-item-footer";
      const remaining = document.createElement("span");
      remaining.textContent =
        ratio > 1
          ? `${window.easyExpenseContext.formatCurrency(spent - budget.amount)} over budget`
          : `${window.easyExpenseContext.formatCurrency(budget.amount - spent)} remaining`;
      const remove = document.createElement("button");
      remove.type = "button";
      remove.className = "feature-delete";
      remove.textContent = "Remove";
      remove.addEventListener("click", () => deleteBudget(budget.id));
      footer.append(remaining, remove);
      row.append(heading, progress, footer);
      budgetList.appendChild(row);
    });
  }

  async function deleteBudget(id) {
    const params = new URLSearchParams({ id });
    const familyId = currentFamilyId();
    if (familyId !== null) params.set("family_id", familyId);
    try {
      await window.easyExpenseContext.requestJson(`budgets.php?${params}`, {
        method: "DELETE",
      });
      await loadBudgets();
      renderAlerts();
      toast("Budget removed.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function loadRecurring() {
    const familyId = currentFamilyId();
    const params = new URLSearchParams();
    if (familyId !== null) params.set("family_id", familyId);
    const result = await window.easyExpenseContext.requestJson(
      `recurring.php?${params}`
    );
    recurringItems = result.recurring;
    renderRecurring();
  }

  function renderRecurring() {
    recurringList.replaceChildren();
    if (recurringItems.length === 0) {
      const empty = document.createElement("p");
      empty.className = "feature-intro";
      empty.textContent = "No recurring expenses set up.";
      recurringList.appendChild(empty);
      return;
    }

    recurringItems.forEach((item) => {
      const row = document.createElement("div");
      row.className = "recurring-item";
      const heading = document.createElement("div");
      heading.className = "recurring-item-heading";
      const title = document.createElement("strong");
      title.textContent = item.text;
      const amount = document.createElement("span");
      amount.textContent = `${window.easyExpenseContext.formatCurrency(item.amount)} / month`;
      heading.append(title, amount);
      const meta = document.createElement("div");
      meta.className = "recurring-item-meta";
      meta.textContent = `${item.category} · ${item.payment_method} · on day ${item.day_of_month}`;
      row.append(heading, meta);

      if (item.can_delete) {
        const remove = document.createElement("button");
        remove.type = "button";
        remove.className = "feature-delete";
        remove.textContent = "Stop recurring";
        remove.addEventListener("click", () => deleteRecurring(item.id));
        row.appendChild(remove);
      }
      recurringList.appendChild(row);
    });
  }

  async function deleteRecurring(id) {
    const params = new URLSearchParams({ id });
    const familyId = currentFamilyId();
    if (familyId !== null) params.set("family_id", familyId);
    try {
      await window.easyExpenseContext.requestJson(`recurring.php?${params}`, {
        method: "DELETE",
      });
      await loadRecurring();
      toast("Recurring expense stopped. Existing entries were kept.");
    } catch (error) {
      toast(error.message);
    }
  }

  function renderAlerts() {
    const reminders = [];
    const [year, month] = monthPicker.value.split("-").map(Number);
    const monthExpenses = window.easyExpenseContext
      .getTransactions()
      .filter((expense) => {
        const date = new Date(`${expense.date}T00:00:00`);
        return date.getFullYear() === year && date.getMonth() + 1 === month;
      });

    budgets.forEach((budget) => {
      const spent = monthExpenses
        .filter(
          (expense) =>
            budget.category === "Overall" || expense.category === budget.category
        )
        .reduce((sum, expense) => sum + Math.abs(expense.amount), 0);
      const ratio = spent / budget.amount;
      if (ratio >= 0.8) {
        reminders.push({
          icon: "fa-bullseye",
          text: `${budget.category} budget is ${ratio >= 1 ? "over its limit" : "at " + Math.round(ratio * 100) + "%"}.`,
        });
      }
    });

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    recurringItems.forEach((item) => {
      const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0).getDate();
      let dueDate = new Date(
        today.getFullYear(),
        today.getMonth(),
        Math.min(item.day_of_month, lastDay)
      );
      if (dueDate < today) {
        const nextMonth = new Date(today.getFullYear(), today.getMonth() + 1, 1);
        const nextLastDay = new Date(
          nextMonth.getFullYear(),
          nextMonth.getMonth() + 1,
          0
        ).getDate();
        dueDate = new Date(
          nextMonth.getFullYear(),
          nextMonth.getMonth(),
          Math.min(item.day_of_month, nextLastDay)
        );
      }
      const daysUntilDue = Math.round((dueDate - today) / 86400000);
      if (daysUntilDue <= 7) {
        const dueLabel = daysUntilDue === 0
          ? "today"
          : `in ${daysUntilDue} ${daysUntilDue === 1 ? "day" : "days"}`;
        reminders.push({
          icon: "fa-repeat",
          text: `${item.text} is due ${dueLabel}.`,
        });
      }
    });

    alertList.replaceChildren();
    reminders.forEach((reminder) => {
      const row = document.createElement("div");
      row.className = "alert-item";
      const icon = document.createElement("i");
      icon.className = `fas ${reminder.icon}`;
      const text = document.createElement("span");
      text.textContent = reminder.text;
      row.append(icon, text);
      alertList.appendChild(row);
    });
    alertCard.hidden = reminders.length === 0;
  }

  async function loadSettlements() {
    const familyId = currentFamilyId();
    if (window.easyExpenseContext.getScope() !== "family" || familyId === null) {
      settlementList.replaceChildren();
      settlementCard.hidden = true;
      return;
    }
    const result = await window.easyExpenseContext.requestJson(
      `expense-splits.php?action=summary&family_id=${encodeURIComponent(familyId)}`
    );
    settlementList.replaceChildren();
    result.settlements.forEach((settlement) => {
      const row = document.createElement("div");
      row.className = "settlement-item";
      const description = document.createElement("div");
      const title = document.createElement("strong");
      title.textContent = `${settlement.debtor_name} owes ${settlement.payer_name}`;
      const detail = document.createElement("span");
      detail.textContent = `${settlement.description} · ${window.easyExpenseContext.formatCurrency(settlement.amount)}`;
      description.append(title, detail);
      row.appendChild(description);
      if (settlement.can_settle) {
        const settle = document.createElement("button");
        settle.type = "button";
        settle.className = "button button-secondary";
        settle.textContent = "Mark settled";
        settle.addEventListener("click", () =>
          settleShare(settlement.expense_id, settlement.user_id)
        );
        row.appendChild(settle);
      }
      settlementList.appendChild(row);
    });
    settlementCard.hidden = result.settlements.length === 0;
  }

  async function settleShare(expenseId, shareUserId) {
    try {
      await window.easyExpenseContext.requestJson("expense-splits.php", {
        method: "POST",
        body: JSON.stringify({
          action: "settle",
          family_id: currentFamilyId(),
          expense_id: expenseId,
          user_id: shareUserId,
        }),
      });
      await Promise.all([loadSettlements(), refreshOpenSplit()]);
      toast("Share marked as settled.");
    } catch (error) {
      toast(error.message);
    }
  }

  const splitPanel = document.getElementById("split-panel");
  const splitForm = document.getElementById("split-form");
  const splitMode = document.getElementById("split-mode");
  const splitMemberList = document.getElementById("split-member-list");
  const splitCurrentList = document.getElementById("split-current-list");
  const splitValidation = document.getElementById("split-validation-message");
  let openSplitExpense = null;
  let openSplitDetails = null;

  function splitParticipantsFromForm() {
    return [...splitMemberList.querySelectorAll(".split-member-row")]
      .filter((row) => row.querySelector('input[type="checkbox"]').checked)
      .map((row) => ({
        user_id: Number(row.dataset.userId),
        amount: row.querySelector(".split-share-amount").value,
      }));
  }

  function updateSplitValidation() {
    if (!openSplitDetails) return false;
    const participants = splitParticipantsFromForm();
    const payerId = openSplitDetails.expense.payer_id;
    const hasPayer = participants.some((item) => item.user_id === payerId);
    let message = "";
    let valid = participants.length >= 2 && hasPayer;
    if (!hasPayer) message = "Include the person who paid for the expense.";
    else if (participants.length < 2) message = "Choose at least two family members.";
    else if (splitMode.value === "custom") {
      const totalCents = Math.round(openSplitDetails.expense.amount * 100);
      const shareCents = participants.map((item) => Math.round(Number(item.amount) * 100));
      if (shareCents.some((amount) => !Number.isInteger(amount) || amount <= 0)) {
        valid = false;
        message = "Enter a positive amount for each selected person.";
      } else if (shareCents.reduce((sum, amount) => sum + amount, 0) !== totalCents) {
        valid = false;
        message = `Shares must add up to ${window.easyExpenseContext.formatCurrency(openSplitDetails.expense.amount)}.`;
      }
    }
    splitValidation.textContent = message || "The person who paid is marked settled automatically.";
    splitForm.querySelector('button[type="submit"]').disabled = !valid;
    return valid;
  }

  function renderSplitForm(details) {
    openSplitDetails = details;
    const locked = details.shares.some(
      (share) => share.user_id !== details.expense.payer_id && share.settled
    );
    splitForm.hidden = !details.expense.may_manage || locked;
    splitMemberList.replaceChildren();
    const existingShares = new Map(
      details.shares.map((share) => [share.user_id, share.amount])
    );
    details.members.forEach((member) => {
      const row = document.createElement("label");
      row.className = "split-member-row";
      row.dataset.userId = String(member.id);
      const checkbox = document.createElement("input");
      checkbox.type = "checkbox";
      checkbox.checked = existingShares.size
        ? existingShares.has(member.id)
        : true;
      checkbox.disabled = member.id === details.expense.payer_id;
      const name = document.createElement("span");
      name.textContent = member.id === details.expense.payer_id
        ? `${member.name} (payer)`
        : member.name;
      const amount = document.createElement("input");
      amount.className = "split-share-amount";
      amount.type = "number";
      amount.min = "0.01";
      amount.max = "99999999.99";
      amount.step = "0.01";
      amount.placeholder = "0.00";
      amount.value = existingShares.has(member.id)
        ? existingShares.get(member.id).toFixed(2)
        : "";
      amount.hidden = splitMode.value !== "custom";
      amount.setAttribute("aria-label", `${member.name}'s share`);
      checkbox.addEventListener("change", updateSplitValidation);
      amount.addEventListener("input", updateSplitValidation);
      row.append(checkbox, name, amount);
      splitMemberList.appendChild(row);
    });
    updateSplitValidation();
  }

  function renderCurrentShares(details) {
    splitCurrentList.replaceChildren();
    if (details.shares.length === 0) {
      const empty = document.createElement("p");
      empty.className = "feature-intro";
      empty.textContent = "This expense has not been split yet.";
      splitCurrentList.appendChild(empty);
      return;
    }
    details.shares.forEach((share) => {
      const row = document.createElement("div");
      row.className = "split-current-item";
      const text = document.createElement("span");
      text.textContent = `${share.name} · ${window.easyExpenseContext.formatCurrency(share.amount)} · ${share.settled ? "Settled" : "Outstanding"}`;
      row.appendChild(text);
      if (share.can_settle && !share.settled) {
        const settle = document.createElement("button");
        settle.type = "button";
        settle.className = "feature-delete";
        settle.textContent = "Mark settled";
        settle.addEventListener("click", () =>
          settleShare(details.expense.id, share.user_id)
        );
        row.appendChild(settle);
      }
      splitCurrentList.appendChild(row);
    });
  }

  async function refreshOpenSplit() {
    if (!openSplitExpense || splitPanel.hidden) return;
    const familyId = currentFamilyId();
    if (familyId === null) return;
    const params = new URLSearchParams({
      family_id: String(familyId),
      expense_id: String(openSplitExpense.id),
    });
    const details = await window.easyExpenseContext.requestJson(
      `expense-splits.php?${params}`
    );
    if (details.shares.length > 1) {
      const amounts = details.shares.map((share) => Math.round(share.amount * 100));
      splitMode.value = Math.max(...amounts) - Math.min(...amounts) <= 1
        ? "equal"
        : "custom";
    }
    document.getElementById("split-expense-title").textContent =
      `${details.expense.description} · ${window.easyExpenseContext.formatCurrency(details.expense.amount)}`;
    renderCurrentShares(details);
    renderSplitForm(details);
  }

  async function openSplit(transaction) {
    openSplitExpense = transaction;
    splitPanel.hidden = false;
    splitMode.value = "equal";
    try {
      await refreshOpenSplit();
    } catch (error) {
      splitPanel.hidden = true;
      toast(error.message);
    }
  }

  async function saveSplit(event) {
    event.preventDefault();
    if (!openSplitDetails || !updateSplitValidation()) return;
    const participants = splitParticipantsFromForm();
    const body = {
      action: "save",
      family_id: currentFamilyId(),
      expense_id: openSplitDetails.expense.id,
      mode: splitMode.value,
      participants: splitMode.value === "equal"
        ? participants.map((item) => item.user_id)
        : participants,
    };
    try {
      await window.easyExpenseContext.requestJson("expense-splits.php", {
        method: "POST",
        body: JSON.stringify(body),
      });
      await Promise.all([
        refreshOpenSplit(),
        loadSettlements(),
        window.easyExpenseContext.loadTransactions(),
      ]);
      toast("Bill split saved.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function processDueRecurring() {
    const result = await window.easyExpenseContext.requestJson("recurring.php", {
      method: "POST",
      body: JSON.stringify({
        action: "process-due",
        family_id: currentFamilyId(),
      }),
    });
    if (result.generated_count > 0) {
      await window.easyExpenseContext.loadTransactions();
      toast(`${result.generated_count} recurring ${result.generated_count === 1 ? "expense was" : "expenses were"} added.`);
    }
  }

  async function scopeChanged() {
    const familyId = currentFamilyId();
    if (window.easyExpenseContext.getScope() === "family" && familyId === null) {
      budgets = [];
      recurringItems = [];
      customCategories = [];
      updateCategoryOptions();
      renderCategories();
      renderBudgets();
      renderRecurring();
      renderAlerts();
      settlementCard.hidden = true;
      return;
    }

    await processDueRecurring();
    await Promise.all([loadBudgets(), loadRecurring(), loadCategories()]);
    await loadSettlements();
    renderAlerts();
  }

  async function saveBudget(event) {
    event.preventDefault();
    const amount = document.getElementById("budget-amount").value;
    try {
      await window.easyExpenseContext.requestJson("budgets.php", {
        method: "POST",
        body: JSON.stringify({
          action: "save",
          category: document.getElementById("budget-category").value,
          amount: Number(amount),
          month: monthPicker.value,
          family_id: currentFamilyId(),
        }),
      });
      budgetForm.reset();
      await loadBudgets();
      renderAlerts();
      toast("Monthly budget saved.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function saveRecurring(event) {
    event.preventDefault();
    try {
      await window.easyExpenseContext.requestJson("recurring.php", {
        method: "POST",
        body: JSON.stringify({
          action: "create",
          text: document.getElementById("recurring-text").value.trim(),
          amount: Number(document.getElementById("recurring-amount").value),
          category: document.getElementById("recurring-category").value,
          payment_method: document.getElementById("recurring-payment-method").value,
          day_of_month: Number(document.getElementById("recurring-day").value),
          family_id: currentFamilyId(),
        }),
      });
      recurringForm.reset();
      document.getElementById("recurring-day").value = "1";
      await loadRecurring();
      await processDueRecurring();
      toast("Recurring expense added.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function saveProfile(event) {
    event.preventDefault();
    try {
      const result = await window.easyExpenseContext.requestJson("account.php", {
        method: "POST",
        body: JSON.stringify({
          action: "profile",
          name: document.getElementById("setting-name").value,
          email: document.getElementById("setting-email").value,
          currency: document.getElementById("setting-currency").value,
        }),
      });
      profile = result.profile;
      window.easyExpenseContext.setCurrencyCode(profile.currency);
      document.querySelector(".welcome-copy h1").textContent =
        `Welcome back, ${profile.name}.`;
      toast("Profile and currency updated.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function savePassword(event) {
    event.preventDefault();
    try {
      await window.easyExpenseContext.requestJson("account.php", {
        method: "POST",
        body: JSON.stringify({
          action: "password",
          current_password: document.getElementById("current-password").value,
          new_password: document.getElementById("new-password").value,
        }),
      });
      document.getElementById("password-form").reset();
      toast("Password updated.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function downloadBackup() {
    try {
      const response = await fetch("backup.php", {
        headers: { Accept: "application/json" },
      });
      if (!response.ok) {
        const result = await response.json();
        throw new Error(result.error || "Unable to download your backup.");
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `easyexpense-backup-${new Date().toISOString().slice(0, 10)}.json`;
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      toast("Personal backup downloaded.");
    } catch (error) {
      toast(error.message);
    }
  }

  async function restoreBackup(file) {
    if (file.size > 5 * 1024 * 1024) {
      toast("Backup file must be smaller than 5 MB.");
      return;
    }
    if (!confirm("Restore personal expenses from this backup? Existing expenses will not be replaced.")) {
      return;
    }

    try {
      const backup = JSON.parse(await file.text());
      const result = await window.easyExpenseContext.requestJson("backup.php", {
        method: "POST",
        body: JSON.stringify(backup),
      });
      if (window.easyExpenseContext.getScope() === "self") {
        await window.easyExpenseContext.loadTransactions();
      }
      toast(`Restore complete: ${result.imported} added, ${result.skipped} already present.`);
    } catch (error) {
      toast(error instanceof SyntaxError ? "The selected file is not valid JSON." : error.message);
    } finally {
      document.getElementById("backup-file").value = "";
    }
  }

  async function rotateInviteCode() {
    const familyId = currentFamilyId();
    if (!familyId || !confirm("Replace this family’s invite code? The old code will stop working.")) {
      return;
    }
    try {
      const result = await window.easyExpenseContext.requestJson("families.php", {
        method: "POST",
        body: JSON.stringify({ action: "rotate-invite", family_id: familyId }),
      });
      document.getElementById("family-invite-code").textContent = result.invite_code;
      toast("Invite code replaced.");
    } catch (error) {
      toast(error.message);
    }
  }

  document.getElementById("open-settings").addEventListener("click", async () => {
    settingsPanel.hidden = !settingsPanel.hidden;
    if (!settingsPanel.hidden) {
      try {
        await loadProfile();
        settingsPanel.scrollIntoView({ behavior: "smooth", block: "start" });
      } catch (error) {
        toast(error.message);
      }
    }
  });
  document.getElementById("close-settings").addEventListener("click", () => {
    settingsPanel.hidden = true;
  });
  document.getElementById("rotate-invite-code").addEventListener("click", rotateInviteCode);
  budgetForm.addEventListener("submit", saveBudget);
  recurringForm.addEventListener("submit", saveRecurring);
  document.getElementById("profile-form").addEventListener("submit", saveProfile);
  document.getElementById("password-form").addEventListener("submit", savePassword);
  document.getElementById("download-backup").addEventListener("click", downloadBackup);
  document.getElementById("restore-backup").addEventListener("click", () => {
    document.getElementById("backup-file").click();
  });
  document.getElementById("backup-file").addEventListener("change", (event) => {
    if (event.currentTarget.files[0]) restoreBackup(event.currentTarget.files[0]);
  });
  monthPicker.addEventListener("change", () => {
    loadBudgets()
      .then(renderAlerts)
      .catch((error) => toast(error.message));
  });
  categoryForm.addEventListener("submit", saveCategory);
  document.getElementById("close-split-panel").addEventListener("click", () => {
    splitPanel.hidden = true;
    openSplitExpense = null;
    openSplitDetails = null;
  });
  splitMode.addEventListener("change", () => {
    splitMemberList.querySelectorAll(".split-share-amount").forEach((input) => {
      input.hidden = splitMode.value !== "custom";
    });
    updateSplitValidation();
  });
  splitForm.addEventListener("submit", saveSplit);
  splitPanel.addEventListener("click", (event) => {
    if (event.target === splitPanel) {
      splitPanel.hidden = true;
      openSplitExpense = null;
      openSplitDetails = null;
    }
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !splitPanel.hidden) {
      splitPanel.hidden = true;
      openSplitExpense = null;
      openSplitDetails = null;
    }
  });

  window.easyExpenseFeatures = {
    async initialize() {
      await loadProfile();
      await scopeChanged();
      await window.easyExpenseContext.loadTransactions();
    },
    monthChanged() {
      return loadBudgets();
    },
    scopeChanged,
    transactionsChanged() {
      renderBudgets();
      renderAlerts();
    },
    openSplit,
  };
})();
