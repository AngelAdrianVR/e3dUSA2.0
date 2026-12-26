<template>
    <Head title="Formato de vacaciones" />

    <div class="vacation-page">
        <div class="no-print print-toolbar">
            <div class="toolbar-controls">
                <a :href="route('users.show', user.id)" class="back-link">
                    <i class="fa-solid fa-arrow-left"></i> Volver al perfil
                </a>
                <label class="toolbar-field">
                    Fecha
                    <input v-model="docDate" type="date" />
                </label>
                <label class="toolbar-field">
                    Vacaciones correspondientes
                    <input v-model.number="vacationDays" type="number" min="0" step="1" class="days-input" />
                </label>
                <span class="available-note">Días disponibles: {{ formatNumber(vacation.available_days) }}</span>
            </div>
            <button type="button" class="print-btn" @click="print">
                <i class="fa-solid fa-print"></i> Imprimir / Guardar como PDF
            </button>
        </div>

        <div class="vacation-document">
            <table class="calc-table">
                <tr>
                    <td colspan="2" class="title-cell">
                        <p>Calculo Vacaciones de:</p>
                        <p class="employee-name">{{ user.name }}</p>
                    </td>
                </tr>
                <tr>
                    <td class="label-cell">Ingreso</td>
                    <td class="value-cell">{{ formatShortDate(vacation.join_date) }}</td>
                </tr>
                <tr>
                    <td class="label-cell">Fecha</td>
                    <td class="value-cell">{{ formatShortDate(docDate) }}</td>
                </tr>
                <tr>
                    <td class="label-cell">Concepto</td>
                    <td class="value-cell">Importe</td>
                </tr>
                <tr>
                    <td class="label-cell">Sueldo semanal</td>
                    <td class="value-cell">
                        <span class="currency-symbol">$</span>
                        <span class="amount">{{ formatNumber(vacation.week_salary) }}</span>
                    </td>
                </tr>
                <tr>
                    <td class="label-cell">Días de la semana</td>
                    <td class="value-cell">{{ daysOfWeek }}</td>
                </tr>
                <tr>
                    <td class="label-cell">Salario diario</td>
                    <td class="value-cell">{{ formatDailySalary }}</td>
                </tr>
            </table>

            <table class="calc-table separated">
                <tr>
                    <td class="label-cell">Años laborados</td>
                    <td class="value-cell">{{ yearsWorked }}</td>
                </tr>
                <tr>
                    <td class="label-cell">Vacaciones correspondientes</td>
                    <td class="value-cell">{{ vacationDays }}</td>
                </tr>
            </table>

            <table class="calc-table separated">
                <tr>
                    <td class="label-cell">Pago de vacaciones</td>
                    <td class="value-cell">
                        <span class="currency-symbol">$</span>
                        <span class="amount">{{ formatNumber(vacationPay) }}</span>
                    </td>
                </tr>
                <tr>
                    <td class="label-cell">Prima vacacional 25%</td>
                    <td class="value-cell">
                        <span class="currency-symbol">$</span>
                        <span class="amount">{{ formatNumber(vacationPremium) }}</span>
                    </td>
                </tr>
                <tr>
                    <td class="label-cell">Total a pagar</td>
                    <td class="value-cell">
                        <span class="currency-symbol">$</span>
                        <span class="amount">{{ formatNumber(totalToPay) }}</span>
                    </td>
                </tr>
            </table>

            <div class="declaration">
                <p>
                    <strong>{{ user.name }}</strong> manifiesto que:
                </p>
                <p>
                    Recibí a mi entera satisfacción las vacaciones correspondientes al año
                    {{ documentYear }} ({{ vacationDays }} {{ vacationDays === 1 ? 'día' : 'días' }}),
                    de las cuales también manifiesto mi conformidad con los cálculos elaborados.
                    Quedan pendientes {{ pendingDays }} {{ pendingDays === 1 ? 'día' : 'días' }}.
                </p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({
    user: Object,
    vacation: Object,
});

const docDate = ref(props.vacation.date);
const vacationDays = ref(Number(props.vacation.vacation_days || 0));

const parseDate = (value) => {
    if (!value) return null;
    const date = new Date(`${String(value).slice(0, 10)}T00:00:00`);
    return isNaN(date) ? null : date;
};

const formatShortDate = (value) => {
    const date = parseDate(value);
    if (!date) return 'N/A';
    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    return `${day}/${month}/${date.getFullYear()}`;
};

const formatNumber = (value) =>
    Number(value ?? 0).toLocaleString('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

const yearsWorked = computed(() => {
    const join = parseDate(props.vacation.join_date);
    const reference = parseDate(docDate.value);
    if (!join || !reference) return Number(props.vacation.years_worked || 0);

    let years = reference.getFullYear() - join.getFullYear();
    const anniversary = new Date(reference.getFullYear(), join.getMonth(), join.getDate());
    if (reference < anniversary) years--;

    return Math.max(1, years + 1);
});

const annualVacationDays = computed(() => {
    const completedYears = Math.max(0, yearsWorked.value - 1);
    if (completedYears >= 30) return 32;
    if (completedYears >= 25) return 30;
    if (completedYears >= 20) return 28;
    if (completedYears >= 15) return 26;
    if (completedYears >= 10) return 24;
    if (completedYears >= 5) return 22;
    return 12 + (2 * completedYears);
});

const normalizedVacationDays = computed(() => {
    const days = Math.floor(Number(vacationDays.value) || 0);
    return Math.max(0, days);
});

const daysOfWeek = computed(() => Number(props.vacation.days_of_week || 7));

const dailySalary = computed(() => Number(props.vacation.week_salary || 0) / daysOfWeek.value);

const formatDailySalary = computed(() =>
    dailySalary.value.toLocaleString('es-MX', {
        minimumFractionDigits: 7,
        maximumFractionDigits: 7,
    })
);

const vacationPay = computed(() => Math.floor(normalizedVacationDays.value * dailySalary.value));

const vacationPremium = computed(() => Math.floor(normalizedVacationDays.value * dailySalary.value * 0.25));

const totalToPay = computed(() => vacationPay.value + vacationPremium.value);

const pendingDays = computed(() => Math.max(0, annualVacationDays.value - normalizedVacationDays.value));

const documentYear = computed(() => {
    const reference = parseDate(docDate.value);
    return reference ? reference.getFullYear() : props.vacation.year;
});

const print = () => window.print();
</script>

<style>
html,
body {
    background: #ffffff !important;
    color: #000000 !important;
    margin: 0;
    padding: 0;
    font-family: Arial, Helvetica, sans-serif;
}

.print-toolbar {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 100;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    background: #f3f4f6;
    border-bottom: 1px solid #d1d5db;
    padding: 10px 20px;
    font-size: 13px;
}

.toolbar-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
}

.back-link {
    color: #1d4ed8;
    font-weight: 600;
    text-decoration: none;
}

.back-link:hover {
    text-decoration: underline;
}

.toolbar-field {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #374151;
    font-weight: 600;
}

.toolbar-field input {
    border: 1px solid #d1d5db;
    border-radius: 5px;
    padding: 5px 8px;
    background: #ffffff;
    color: #111827;
    font-size: 13px;
}

.days-input {
    width: 72px;
}

.available-note {
    color: #6b7280;
}

.print-btn {
    background: #2563eb;
    color: #ffffff;
    border: none;
    border-radius: 6px;
    padding: 10px 20px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
}

.print-btn:hover {
    background: #1d4ed8;
}

.vacation-page {
    min-height: 100vh;
    padding-top: 76px;
    background: #ffffff;
    color: #000000;
}

.vacation-document {
    width: 680px;
    max-width: calc(100% - 32px);
    margin: 0 auto;
    padding: 34px 0 60px;
}

.calc-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 17px;
}

.calc-table.separated {
    margin-top: 18px;
}

.calc-table td {
    border: 1.5px solid #000000;
    padding: 3px 7px;
    vertical-align: middle;
}

.calc-table .title-cell {
    height: 102px;
    text-align: center;
    padding-top: 12px;
}

.calc-table .title-cell p {
    margin: 0;
}

.calc-table .employee-name {
    margin-top: 38px !important;
}

.calc-table .label-cell {
    width: 62%;
    text-align: left;
}

.calc-table .value-cell {
    width: 38%;
    text-align: right;
    white-space: nowrap;
}

.currency-symbol {
    float: left;
    padding-left: 6px;
}

.amount {
    display: inline-block;
    min-width: 96px;
    text-align: right;
    padding-right: 12px;
}

.declaration {
    margin-top: 78px;
    padding-top: 7px;
    border-top: 2.5px solid #000000;
    font-size: 17px;
    line-height: 1.35;
    text-align: center;
}

.declaration p {
    margin: 0;
}

@media print {
    @page {
        margin: 12mm;
    }

    .no-print {
        display: none !important;
    }

    .vacation-page {
        padding-top: 0;
    }

    .vacation-document {
        width: 100%;
        max-width: none;
        margin: 0;
        padding: 0;
    }
}
</style>
