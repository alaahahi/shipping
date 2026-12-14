<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import Modal from "@/Components/Modal.vue";
import { Head, Link, useForm } from "@inertiajs/inertia-vue3";
import { Inertia } from "@inertiajs/inertia";
import { onMounted, ref, watch, computed, nextTick } from 'vue';
import { TailwindPagination } from "laravel-vue-pagination";
import InputLabel from "@/Components/InputLabel.vue";
import TextInput from "@/Components/TextInput.vue";
import axios from "axios";
import ModalDelCar from "@/Components/ModalDelCar.vue";
import ModalEditCars from "@/Components/ModalEditCar_S.vue";
import ModalAddCarPayment from "@/Components/ModalAddCarPayment.vue";
import ModalAddCarContracts from "@/Components/ModalAddCarContracts.vue";
import ModalEditCarContracts from "@/Components/ModalEditCarContracts.vue";
import ModalAddExitCar from "@/Components/ModalAddExitCar.vue";
import ModalShowExitCar from "@/Components/ModalShowExitCar.vue";
import ModalShowDriving from "@/Components/ModalShowDriving.vue";
import ModalCarRegistrationDetails from "@/Components/ModalCarRegistrationDetails.vue";
import ModalCarExpensesBreakdown from "@/Components/ModalCarExpensesBreakdown.vue";


import print from "@/Components/icon/print.vue";
import pay from "@/Components/icon/pay.vue";
import trash from "@/Components/icon/trash.vue";
import edit from "@/Components/icon/edit.vue";
import exit from "@/Components/icon/exit.vue";
import show from "@/Components/icon/show.vue";
import document from "@/Components/icon/document.vue";
import { formatBaghdadTimestamp } from "@/utils/datetime";

import newContracts from "@/Components/icon/new.vue";

import { useToast } from "vue-toastification";
import { debounce } from "lodash";
let toast = useToast();
let sums= ref(0);
let laravelData = ref({});
let isLoading = ref(0);
let from = ref(0);
let to = ref(0);
let indexs=1;
let showPaymentForm = ref(false);
let showModalEditCars = ref(false);
let showModalDelCar = ref(false);
let showModalAddCarPayment = ref(false);
let showErorrAmount = ref(false);
let showTransactions= ref(false);
let showComplatedCars = ref(false);
let showPaymentsInTable = ref(false);
let isDataLoaded = ref(false);
let showModalExpensesBreakdown = ref(false);
let expensesBreakdownCar = ref(null);

function openExpensesBreakdown(carItem) {
  expensesBreakdownCar.value = carItem;
  showModalExpensesBreakdown.value = true;
}

function onExpensesBreakdownSaved() {
  getResultsSelect();
}
let showModalAddCarContracts =  ref(false);
let showModalEditCarContracts =  ref(false);
let showModalAddExitCar = ref(false);
let showModalShowExitCar = ref(false);
let showModalShowDriving = ref(false);
let showModalCarRegistrationDetails = ref(false);
let registrationCarId = ref(null);
let total = ref(0);
let formData = ref({});
let formDriving = ref({});
let filterTag = ref('');
let tagOptions = ref([]);
const showTagManagerModal = ref(false);
const tagModalCar = ref(null);
const tagModalSelectedTagId = ref("");
const tagModalLoading = ref(false);

let note = ref('');
let amount = ref(0);

// Najoom Check
const najoomCheckOpen = ref(false);
const najoomCheckLoading = ref(false);
const najoomCheckResults = ref([]);
const najoomMisassigned = ref([]);
const najoomConfirmed = ref([]);
const najoomTotalMatched = ref(0);
const najoomSelectedVins = ref([]);
const najoomShowMissing = ref(true);
const najoomShowMisassigned = ref(true);
const najoomShowConfirmed = ref(false);
const najoomImporting = ref(false);

const najoomAllSelected = computed(
  () => najoomCheckResults.value.length > 0 &&
        najoomCheckResults.value.every(v => najoomSelectedVins.value.includes(v.vin))
);

const najoomConfirmedVins = computed(() =>
  new Set(najoomConfirmed.value.map(v => v.vin.toUpperCase()))
);

function najoomToggleVin(vin) {
  if (najoomSelectedVins.value.includes(vin)) {
    najoomSelectedVins.value = najoomSelectedVins.value.filter(v => v !== vin);
  } else {
    najoomSelectedVins.value = [...najoomSelectedVins.value, vin];
  }
}

function najoomToggleAll() {
  if (najoomAllSelected.value) {
    najoomSelectedVins.value = [];
  } else {
    najoomSelectedVins.value = najoomCheckResults.value.map(v => v.vin);
  }
}

async function checkNajoom() {
  najoomCheckOpen.value = true;
  najoomCheckLoading.value = true;
  najoomSelectedVins.value = [];
  try {
    const { data } = await axios.get(`/api/najoom/check/${props.client_id}`);
    najoomCheckResults.value = data.vehicles || [];
    najoomMisassigned.value = data.misassigned || [];
    najoomConfirmed.value = data.confirmed || [];
    najoomTotalMatched.value = data.total ?? najoomCheckResults.value.length;
  } catch {
    toast.error('فشل الاتصال بـ shipinghalf');
  } finally {
    najoomCheckLoading.value = false;
  }
}

async function importSelectedNajoom() {
  const toImport = najoomCheckResults.value.filter(v => najoomSelectedVins.value.includes(v.vin));
  if (!toImport.length) return;
  najoomImporting.value = true;
  let success = 0;
  for (const vehicle of toImport) {
    try {
      await axios.post('/api/najoom/import', {
        client_id: props.client_id,
        vin: vehicle.vin,
        make: vehicle.make,
        model: vehicle.model,
        year: vehicle.year,
        consignee_name: vehicle.consignee_name,
      });
      najoomCheckResults.value = najoomCheckResults.value.filter(v => v.vin !== vehicle.vin);
      najoomSelectedVins.value = najoomSelectedVins.value.filter(s => s !== vehicle.vin);
      success++;
    } catch (e) {
      const msg = e.response?.data?.message || 'فشل: ' + vehicle.vin;
      toast.error(msg);
    }
  }
  najoomImporting.value = false;
  if (success) {
    toast.success(`تمت إضافة ${success} سيارة`);
    getResultsSelect();
  }
}

let client_Select = ref(0);
let showReceiveBtn = ref(0);
let showModalAddPayFromBalanceCar = ref(false);
let showModalDelPayFromBalanceCar = ref(false);

// يجب تعريف props قبل استخدامها في أي مكان
const props = defineProps({
  url: String,
  clients: Array,
  client_id: String,
  client: Object,
  q:String,
  company_name: String,
  config: [Array, Object]
});

const DIRECT_DISCOUNT_BASE_DEFAULT = 130000;

function carDirectDiscountBase(car) {
  const n = Number(car?.direct_discount_base);
  if (Number.isFinite(n) && n > 0) {
    return n;
  }
  return DIRECT_DISCOUNT_BASE_DEFAULT;
}

function manifestCustomsAmount(dinarS, car) {
  const base = carDirectDiscountBase(car);
  if (!base) {
    return 0;
  }
  return Number(((Number(dinarS || 0) / base) * 100).toFixed(0)) || 0;
}

function actualCustomsAmount(dinarS, dolarPriceS) {
  const rate = Number(dolarPriceS);
  if (!rate) {
    return 0;
  }
  return Number(((Number(dinarS || 0) / rate) * 100).toFixed(0)) || 0;
}

function directDiscountAmount(dinarS, dolarPriceS, car) {
  return manifestCustomsAmount(dinarS, car) - actualCustomsAmount(dinarS, dolarPriceS);
}

const vinSearchInput = ref(props.q ?? '');

const activeVinQuery = computed(() => String(vinSearchInput.value ?? props.q ?? '').trim());

const vinMatchCount = computed(() => {
  const query = getNormalizedVinQuery();
  if (!query || query.length < 2) {
    return 0;
  }
  const cars = laravelData.value?.data;
  if (!Array.isArray(cars) || !cars.length) {
    return 0;
  }
  return cars.reduce((count, car) => count + (identifierMatchesQuery(car, query) ? 1 : 0), 0);
});

const vinSearchStatusText = computed(() => {
  const query = activeVinQuery.value;
  if (!query) {
    return '';
  }
  if (query.length < 2) {
    return 'أدخل حرفين على الأقل…';
  }
  if (!isDataLoaded.value) {
    return 'جاري التحميل…';
  }
  if (vinMatchCount.value > 0) {
    return `نتيجة: ${vinMatchCount.value}`;
  }
  return 'لا توجد مطابقة';
});

function clearVinSearch() {
  vinSearchInput.value = '';
  resetQueryBehaviour();
}

function focusVinSearchResult() {
  if (!activeVinQuery.value || activeVinQuery.value.length < 2) {
    return;
  }
  resetQueryBehaviour();
  applyVinSearchBehavior(laravelData.value?.data || []);
}

const currentClientId = computed(() => {
  if (client_Select.value && client_Select.value !== 0 && client_Select.value !== "undefined") {
    return client_Select.value;
  }
  return props.client_id;
});

let clientPhone = ref('');
let isSavingPhone = ref(false);
const allowAutoSavePhone = ref(false);

function normalizeIdentifier(value) {
  if (value === undefined || value === null) {
    return '';
  }
  return value.toString().replace(/[\s-]+/g, '').toUpperCase();
}

function extractIdentifiersFromDescription(description) {
  if (!description || typeof description !== 'string') {
    return [];
  }
  const matches = description.match(/[A-Za-z0-9]+/g) || [];
  return matches
    .map((segment) => normalizeIdentifier(segment))
    .filter((segment) => segment.length >= 3)
    .filter((segment, index, self) => segment && self.indexOf(segment) === index);
}

const highlightPalette = [
  '#F97316', // orange
  '#10B981', // emerald
  '#3B82F6', // blue
  '#EC4899', // pink
  '#F59E0B', // amber
  '#22D3EE', // cyan
  '#8B5CF6', // violet
  '#F87171', // red
  '#14B8A6', // teal
  '#A855F7', // purple
];

function getHighlightColorForPayment(payment) {
  const base = Number(payment?.id ?? 0) || payment?.description?.length || 0;
  const index = Math.abs(base) % highlightPalette.length;
  return highlightPalette[index];
}

function withAlpha(hexColor, alpha = 0.15) {
  if (!hexColor) {
    return `rgba(0,0,0,${alpha})`;
  }
  let hex = hexColor.replace('#', '');
  if (hex.length === 3) {
    hex = hex.split('').map((char) => char + char).join('');
  }
  const bigint = parseInt(hex, 16);
  const r = (bigint >> 16) & 255;
  const g = (bigint >> 8) & 255;
  const b = bigint & 255;
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

const saveClientPhone = debounce(async (value) => {
  if (!currentClientId.value) {
    return;
  }
  try {
    isSavingPhone.value = true;
    await axios.post("/api/updateClientPhone", {
      userId: currentClientId.value,
      phone: value
    });
    toast.success("تم تحديث رقم الهاتف بنجاح", {
      timeout: 2000,
      position: "bottom-right",
      rtl: true,
    });
  } catch (error) {
    console.error(error);
    toast.error("لم يتم تحديث رقم الهاتف", {
      timeout: 3000,
      position: "bottom-right",
      rtl: true,
    });
  } finally {
    isSavingPhone.value = false;
  }
}, 3000);

watch(clientPhone, (newVal, oldVal) => {
  if (!allowAutoSavePhone.value) {
    return;
  }
  if (newVal === oldVal) {
    return;
  }
  saveClientPhone(newVal);
});

function syncClientPhone(phone) {
  allowAutoSavePhone.value = false;
  clientPhone.value = phone ?? '';
  nextTick(() => {
    allowAutoSavePhone.value = true;
  });
}

const isClientPhoneTooLong = computed(() => {
  return clientPhone.value ? String(clientPhone.value).length > 10 : false;
});

const isFilterActive = computed(() => {
  const fromVal = from.value && from.value !== 0 && from.value !== '0' && from.value !== '';
  const toVal = to.value && to.value !== 0 && to.value !== '0' && to.value !== '';
  return Boolean(fromVal || toVal);
});

const paymentIdentifierLookup = computed(() => {
  if (!showComplatedCars.value) {
    return Object.create(null);
  }
  const lookup = Object.create(null);
  mergedData.value.forEach((item) => {
    if (item.type === 'payment' && Array.isArray(item.relatedIdentifiers) && item.relatedIdentifiers.length) {
      item.relatedIdentifiers.forEach((identifier) => {
        if (!identifier) {
          return;
        }
        if (!lookup[identifier]) {
          lookup[identifier] = [];
        }
        const color = item.highlightColor || highlightPalette[0];
        if (!lookup[identifier].includes(color)) {
          lookup[identifier].push(color);
        }
      });
    }
  });
  return lookup;
});

function getIdentifierColors(identifiers) {
  const colors = [];
  identifiers.forEach((identifier) => {
    if (!identifier) {
      return;
    }
    const list = paymentIdentifierLookup.value[identifier];
    if (Array.isArray(list)) {
      list.forEach((color) => {
        if (color && !colors.includes(color)) {
          colors.push(color);
        }
      });
    }
  });
  return colors;
}

function isCarReferencedByPayment(item) {
  if (!item || item.type !== 'car') {
    return false;
  }
  const identifiers = Array.isArray(item.normalizedIdentifiers)
    ? item.normalizedIdentifiers
    : [
        normalizeIdentifier(item?.data?.car_number),
        normalizeIdentifier(item?.data?.vin),
      ].filter(Boolean);
  return getIdentifierColors(identifiers).length > 0;
}

function paymentReferencesCars(item) {
  return Boolean(item?.type === 'payment' && item?.relatedIdentifiers?.length);
}

function getCarHighlightStyle(item) {
  if (!item || item.type !== 'car') {
    return {};
  }
  const identifiers = Array.isArray(item.normalizedIdentifiers)
    ? item.normalizedIdentifiers
    : [
        normalizeIdentifier(item?.data?.car_number),
        normalizeIdentifier(item?.data?.vin),
      ].filter(Boolean);
  const colors = getIdentifierColors(identifiers);
  if (!colors.length) {
    return {};
  }
  const color = colors[0];
  return {
    boxShadow: `inset 0 -3px 0 ${color}`,
    backgroundColor: withAlpha(color, 0.12),
  };
}

function getPaymentHighlightStyle(item) {
  if (!paymentReferencesCars(item)) {
    return {};
  }
  const color = item.highlightColor || highlightPalette[0];
  return {
    boxShadow: `inset 0 0 0 2px ${withAlpha(color, 0.35)}`,
    backgroundColor: withAlpha(color, 0.12),
  };
}

function getCarHighlightClass(item) {
  return isCarReferencedByPayment(item)
    ? 'car-highlighted'
    : '';
}

let getResults = async (page = 1, shouldCheckBalance = true) => {
  isDataLoaded.value = false;
  const userId = currentClientId.value;
  if (!userId) {
    isDataLoaded.value = true;
    return;
  }
  axios
    .get(`/api/getIndexAccountsSelas?page=${page}&user_id=${userId}&from=${from.value || ""}&to=${to.value || ""}&tag=${filterTag.value || ""}`)
    .then((response) => {
      laravelData.value = response.data;
      client_Select.value = response.data.client.id
      syncClientPhone(response.data?.client?.phone);
      cancelEditingPaymentDescription();
      if (shouldCheckBalance && !isFilterActive.value) {
        checkClientBalance(response.data.cars_sum);
      }
      const cars = Array.isArray(response.data?.data) ? response.data.data : [];
      ensureCompletedCarsVisibleForQuery(cars);
      isDataLoaded.value = true;

      if (activeVinQuery.value && !hasHandledQueryBehavior.value) {
        nextTick(() => applyVinSearchBehavior(cars));
        hasHandledQueryBehavior.value = true;
      }
    })
    .catch((error) => {
      console.error(error);
      isDataLoaded.value = true;
    });
};
function calculateTotalFilteredAmount() {
  try {
    const transactions = Array.isArray(laravelData.value?.transactions)
      ? laravelData.value.transactions
      : [];

    const filteredTransactions = transactions.filter((user) => {
      const amount = Number(user?.amount) || 0;
      return user?.type === "out" && amount < 0 && Number(user?.is_pay) === 1;
    });

    const totalAmount = filteredTransactions.reduce((sum, user) => {
      return sum + (Number(user?.amount) || 0);
    }, 0);

    return { totalAmount };
  } catch (error) {
    return { totalAmount: 0 };
  }
}

const paymentsCount = computed(() => {
  try {
    return laravelData.value?.transactions?.filter(t => t.type === 'out' && t.amount < 0 && t.is_pay === 1).length || 0;
  } catch (error) {
    return 0;
  }
});
function openModalAddPayFromBalanceCar(form = {}) {
  formData.value = form;
  showModalAddPayFromBalanceCar.value = true;
}
function openModalDelPayFromBalanceCar(form = {}) {
  formData.value = form;
  showModalDelPayFromBalanceCar.value = true;
}

function confirmAddPayFromBalanceCar(V) {
  V.balance  =(((calculateTotalFilteredAmount().totalAmount)*-1)-(laravelData.value?.cars_paid))-(laravelData.value?.cars_discount)
   axios
    .post("/api/AddPayFromBalanceCar", V)
    .then((response) => {
      showModalAddPayFromBalanceCar.value = false;
      getResultsSelect();
    })
    .catch((error) => {
      console.error(error);
    });
}
function confirmDelPayFromBalanceCar(V) {
  axios
    .post("/api/DelPayFromBalanceCar", V)
    .then((response) => {
      showModalDelPayFromBalanceCar.value = false;
      getResultsSelect();
    })
    .catch((error) => {
      console.error(error);
    });
}

const getResultsSelect = async (page = 1) => {
  const userId = currentClientId.value;
  if (!userId) {
    return;
  }
  axios
    .get(`/api/getIndexAccountsSelas?page=${page}&user_id=${userId}&from=${from.value || ""}&to=${to.value || ""}&tag=${filterTag.value || ""}`)
    .then((response) => {
      laravelData.value = response.data;
      client_Select.value = response.data.client.id
      syncClientPhone(response.data?.client?.phone);
      cancelEditingPaymentDescription();
      if (!isFilterActive.value) {
        checkClientBalance(response.data.cars_sum);
      }

      const cars = Array.isArray(response.data?.data) ? response.data.data : [];
      ensureCompletedCarsVisibleForQuery(cars);

      if (activeVinQuery.value) {
        nextTick(() => applyVinSearchBehavior(cars));
      }
    })
    .catch((error) => {
      console.error(error);
    });
};

// استدعاء getResults عند تحميل الصفحة
onMounted(() => {
  axios.get('/api/carTags').then((response) => {
    tagOptions.value = response.data || [];
  }).catch((error) => {
    console.error(error);
  });
  getResults();
});

const hasHandledQueryBehavior = ref(false);
const shouldAutoScrollToQuery = ref(true);
const matchedRowElement = ref(null);

function getNormalizedVinQuery() {
  if (!activeVinQuery.value) {
    return '';
  }
  return normalizeIdentifier(activeVinQuery.value);
}

function getCarVinIdentifiers(car) {
  return [
    normalizeIdentifier(car?.vin),
    normalizeIdentifier(car?.car_number),
    normalizeIdentifier(car?.chassis_number),
  ].filter(Boolean);
}

function identifierMatchesQuery(car, queryNormalized) {
  if (!queryNormalized || queryNormalized.length < 2 || !car) {
    return false;
  }
  return getCarVinIdentifiers(car).some((id) => {
    if (id.startsWith(queryNormalized) || queryNormalized.startsWith(id)) {
      return true;
    }
    if (queryNormalized.length >= 4 && id.includes(queryNormalized)) {
      return true;
    }
    if (id.length >= 4 && queryNormalized.includes(id)) {
      return true;
    }
    return false;
  });
}

function matchesCarQuery(car) {
  const query = getNormalizedVinQuery();
  if (!query) {
    return false;
  }
  return identifierMatchesQuery(car, query);
}

function ensureCompletedCarsVisibleForQuery(cars) {
  const query = getNormalizedVinQuery();
  if (!query || !Array.isArray(cars)) {
    return;
  }
  const hasPaidMatch = cars.some(
    (car) => Number(car?.results) === 2 && identifierMatchesQuery(car, query)
  );
  if (hasPaidMatch) {
    showComplatedCars.value = true;
    showPaymentsInTable.value = true;
  }
}

function applyVinSearchBehavior(cars) {
  if (!activeVinQuery.value) {
    return;
  }
  const list = Array.isArray(cars) ? cars : [];
  const matchingCars = list.filter((car) => matchesCarQuery(car));
  if (!matchingCars.length) {
    return;
  }
  ensureCompletedCarsVisibleForQuery(list);
  shouldAutoScrollToQuery.value = true;
  nextTick(() => scrollToHighlightedCar());
}

function resetQueryBehaviour() {
  hasHandledQueryBehavior.value = false;
  shouldAutoScrollToQuery.value = true;
  matchedRowElement.value = null;
}

function scrollToHighlightedCar(retry = 6) {
  if (!shouldAutoScrollToQuery.value || typeof window === 'undefined' || retry <= 0) {
    return;
  }

  if (matchedRowElement.value && typeof matchedRowElement.value.scrollIntoView === 'function') {
    matchedRowElement.value.scrollIntoView({
      behavior: 'smooth',
      block: 'center'
    });
    shouldAutoScrollToQuery.value = false;
    return;
  }

  if (typeof document?.querySelector !== 'function') {
    return;
  }

  window.requestAnimationFrame(() => {
    const el = document.querySelector('[data-car-match="true"]');
    if (el) {
      matchedRowElement.value = el;
      if (typeof el.scrollIntoView === 'function') {
        el.scrollIntoView({
          behavior: 'smooth',
          block: 'center'
        });
        shouldAutoScrollToQuery.value = false;
      }
    } else if (retry > 1) {
      setTimeout(() => scrollToHighlightedCar(retry - 1), 160);
    }
  });
}

function setMatchedRowRef(el, car) {
  const isMatch = matchesCarQuery(car);
  if (!isMatch) {
    return;
  }

  if (el) {
    matchedRowElement.value = el;
  } else if (matchedRowElement.value) {
    matchedRowElement.value = null;
  }
}

// مراقبة تغييرات client_id عند التنقل بين الصفحات
watch(() => props.client_id, (newValue, oldValue) => {
  if (newValue && newValue !== oldValue) {
    // إعادة تعيين القيم عند التنقل لعميل جديد
    from.value = 0;
    to.value = 0;
    showPaymentForm.value = false;
    showTransactions.value = false;
    showComplatedCars.value = false;
    showPaymentsInTable.value = false;
    amount.value = 0;
    note.value = '';
    indexs = 1;
    resetQueryBehaviour();
    getResults();
  }
}, { immediate: false });

const form = useForm();

let showModal = ref(false);


function method1(id) {
  form.get(route("sentToCourt", id));
  getResults();
  showModal.value = false;
}
function openModalDelCar(form = {}) {
  formData.value = form;
  showModalDelCar.value = true;
}
function openModalEditCars(form = {}) {
  formData.value = form;
  if(formData.value.dinar_s==0){
    formData.value.dinar_s=formData.value.dinar
  }

  showModalEditCars.value = true;
}

function openTagManagerModal(car = null) {
  if (!car || !car.id) return;
  tagModalCar.value = car;
  tagModalSelectedTagId.value = "";
  showTagManagerModal.value = true;
}

function closeTagManagerModal() {
  showTagManagerModal.value = false;
  tagModalSelectedTagId.value = "";
  tagModalCar.value = null;
}

const availableTagOptionsForModal = computed(() => {
  const car = tagModalCar.value;
  const used = new Set(((car?.tags) || []).map((t) => Number(t?.id)));
  return (tagOptions.value || []).filter((tag) => !used.has(Number(tag.id)));
});

async function addTagFromListModal() {
  if (!tagModalCar.value?.id || !tagModalSelectedTagId.value || tagModalLoading.value) return;
  tagModalLoading.value = true;
  try {
    const response = await axios.post("/api/addTagToCar", {
      car_id: tagModalCar.value.id,
      tag_id: Number(tagModalSelectedTagId.value),
    });
    if (Array.isArray(response?.data?.car?.tags)) {
      tagModalCar.value.tags = response.data.car.tags;
    }
    tagModalSelectedTagId.value = "";
    toast.success("تمت إضافة التاغ");
    closeTagManagerModal();
  } catch (error) {
    toast.error(error?.response?.data?.message || "تعذر إضافة التاغ");
  } finally {
    tagModalLoading.value = false;
  }
}

async function removeTagFromListModal(tag) {
  if (!tagModalCar.value?.id || !tag?.id || tagModalLoading.value) return;
  if (!confirm(`هل تريد حذف التاغ "${tag.name}"؟`)) return;
  tagModalLoading.value = true;
  try {
    const response = await axios.post("/api/removeTagFromCar", {
      car_id: tagModalCar.value.id,
      tag_id: Number(tag.id),
    });
    if (Array.isArray(response?.data?.car?.tags)) {
      tagModalCar.value.tags = response.data.car.tags;
    } else {
      tagModalCar.value.tags = (tagModalCar.value.tags || []).filter((t) => Number(t.id) !== Number(tag.id));
    }
    toast.success("تم حذف التاغ");
  } catch (error) {
    toast.error(error?.response?.data?.message || "تعذر حذف التاغ");
  } finally {
    tagModalLoading.value = false;
  }
}

function openAddCarPayment(form = {}) {
  formData.value = form;
  formData.value.discountPayment = 0;
  formData.value.notePayment=' بيد '
  showModalAddCarPayment.value = true;
}
function confirmDelCar(V) {
  axios
    .post("/api/DelCar", V)
    .then((response) => {
      showModalDelCar.value = false;
      toast.success("تم حذف السيارة بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
      getResultsSelect();
    })
    .catch((error) => {
      console.error(error);
      toast.error("فشل حذف السيارة", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
    });
}
function confirmUpdateCar(V) {
  showModalEditCars.value = false;

  axios
    .post("/api/updateCarsS", V)
    .then((response) => {
      showModal.value = false;
      toast.success("تم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
      getResultsSelect()

    })
    .catch((error) => {
      
       toast.error("لم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
      getResultsSelect()

    });
}
function confirmAddPayment(V) {
  V.discountPayment = 0;
  axios
    .get(
      `/api/addPaymentCar?car_id=${V.id}&discount=${V.discountPayment}&amount=${V.amountPayment ?? 0}&note=${
        V.notePayment ?? ""
      }`
    )
    .then((response) => {
      showModalAddCarPayment.value = false;
      toast.success(" تم دفع مبلغ دولار " + V.amountPayment + " بنجاح ", {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
      getResultsSelect()
      let transaction=response.data
      window.open(`/api/getIndexAccountsSelas?user_id=${props.client_id}&print=2&transactions_id=${transaction.id}`, '_blank');
    })
    .catch((error) => {
      showModal.value = false;
      console.log(error)
      toast.error("لم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
    });
}
function confirmAddPaymentTotal(amount, client_Select,note) {
  isLoading.value=true
  axios
    .get(
      `/api/addPaymentCarTotal?amount=${amount ?? 0}&discount=0&note=${note}&client_id=${ client_Select ?? 0}`
    )
    .then((response) => {
      showModalAddCarPayment.value = false;
      toast.success(" تم دفع مبلغ دولار " + amount + " بنجاح ", {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
      showPaymentForm.value = false;
      isLoading.value=false
      getResultsSelect()
      resetValuse()
      
      let transaction=response.data

      window.open(`/api/getIndexAccountsSelas?user_id=${props.client_id}&print=2&transactions_id=${transaction.id}`, '_blank');
    })
    .catch((error) => {
      console.log(error)
      showModal.value = false;
      isLoading.value=false

      toast.error("لم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
    });
}
function resetValuse(){
      amount.value=0
      note.value='';
}
function showAddPaymentTotal(){
  showPaymentForm.value = true;
  showTransactions.value=false;
}
function hideAddPaymentTotal(){
  showPaymentForm.value = false;
}
function showTransactionsDiv(){
  showTransactions.value=true;
  showPaymentForm.value = false;
}
function hideTransactionsDiv(){
  showTransactions.value=false;
  
}

function openModalAddCarContracts(form={}) {
  formData.value=form

  formData.value.prices=100
  formData.value.price_dinars=50000

  showModalAddCarContracts.value = true;
}
function openModalEditCarContracts(form={}) {
  formData.value=form

  showModalEditCarContracts.value = true;
}
function openModalAddExitCar(form={}) {
  formData.value=form
  formData.value.createdExit = getTodayDate()

  showModalAddExitCar.value = true;
}
function openModalShowExitCar(form={}) {
  formData.value=form
  showModalShowExitCar.value = true;
}
const drivingTemplate = ref('');

async function loadDrivingTemplate() {
  if (drivingTemplate.value) {
    return drivingTemplate.value;
  }

  try {
    const { data } = await axios.get('/api/driving-authorizations/template');
    drivingTemplate.value = data.text || '';
  } catch (e) {
    drivingTemplate.value = '';
  }

  return drivingTemplate.value;
}

function renderDrivingTemplate(template, values) {
  if (!template) {
    return '';
  }

  return template
    // Keep the recipient name as a placeholder so the PDF renderer can use
    // the current value from the modal's "الاسم كامل" field.
    .replace('(name)', '({name})')
    .replace(/\{(\w+)\}/g, (match, key) => (key === 'name' ? match : (values[key] ?? '')));
}

async function openModalShowDriving(form={}) {
  formDriving.value.car_typeDriving = form.car_type
  formDriving.value.yearDriving = form.year
  formDriving.value.car_colorDriving= form.car_color
  formDriving.value.vinDriving= form.vin
  formDriving.value.nameDriving= props.client.name
  formDriving.value.clientIdDriving= client_Select.value
  formDriving.value.car_numberDriving= form.car_number
  formDriving.value.createdDriving=  getTodayDate()
  formDriving.value.noteDriving = '';
  showModalShowDriving.value = true;

  const template = await loadDrivingTemplate();
  formDriving.value.noteDriving = renderDrivingTemplate(template, {
    name: props.client.name,
    car_type: form.car_type,
    vin: form.vin,
    year: form.year,
    color: form.car_color,
    car_number: form.car_number,
    date: formDriving.value.createdDriving,
  });
}
function carHasRegistrationWorkflow(car) {
  if (car?.has_registration_workflow !== undefined) {
    return Boolean(car.has_registration_workflow);
  }
  return [1, 2, 4].includes(Number(car?.car_have_expenses));
}

function carHasRegistration(car) {
  if (car?.has_registration !== undefined) {
    return Boolean(car.has_registration);
  }
  if (Number(car?.car_have_expenses) === 4) return true;
  if (car?.registration_exchange_rate || Number(car?.registration_linked_usd ?? 0) > 0) {
    return true;
  }
  return carHasRegistrationWorkflow(car) && Number(car?.carexpenses_count ?? 0) > 0;
}

const EGRIBEST_CONTRACT_BASE = 'https://egribest.com/otosale/agreement_new.php?page=New_Register_Agreement';

function getCarVinForContract(car) {
  const vin = String(car?.vin ?? '').trim().toUpperCase();
  return vin.length === 17 ? vin : '';
}

function getEgribestContractUrl(car) {
  const vin = getCarVinForContract(car);
  if (!vin) return '';
  return `${EGRIBEST_CONTRACT_BASE}&VIN=${encodeURIComponent(vin)}`;
}

function openEgribestContract(car) {
  const url = getEgribestContractUrl(car);
  if (!url) return;
  window.open(url, '_blank', 'noopener,noreferrer');
}

function openModalCarRegistrationDetails(car) {
  registrationCarId.value = car.id;
  showModalCarRegistrationDetails.value = true;
}
function calculateAmount(){
  
  let need_payment = laravelData?.value?.client?.wallet?.balance
  console.log(need_payment)
  if(amount.value > need_payment){
    amount.value=need_payment
    showErorrAmount.value = true
    toast.info(" المبلغ اكبر من الدين المطلوب"+" "+amount.value, {
        timeout: 4000,
        position: "bottom-right",
        rtl: true,
      });
      
  }else{
    
    showErorrAmount.value = false
  }

}

function confirmAddCarContracts(V) {
  axios.get(`/api/addCarContracts?car_id=${V.id}&price=${V.prices??0}&price_dinar=${V.price_dinars??0}&paid=${V.paids??0}&paid_dinar=${V.paid_dinars??0}&phone=${V.phone??''}&note=${V.note??''}`)
  .then(response => {
    showModalAddCarContracts.value = false;
    toast.success( " تم دفع مبلغ بنجاح ", {
        timeout: 4000,
        position: "bottom-right",
        rtl: true

      });
      getResultsSelect();


  })
  .catch(error => {
    showModalAddCarContracts.value = false;

    toast.error("لم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true

      });

  })
}
function confirmEditCarContracts(V) {
  axios.get(`/api/editCarContracts?car_id=${V.id}&paid=${V.paids??0}&paid_dinar=${V.paid_dinars??0}&note=${V.notePayment??''}`)
  .then(response => {
    showModalEditCarContracts.value = false;
    toast.success( " تم دفع مبلغ دولار "+V.amountPayment+" بنجاح ", {
        timeout: 3000,
        position: "bottom-right",
        rtl: true

      });
      getResultsSelect();


  })
  .catch(error => {
    showModalEditCarContracts.value = false;

    toast.error("لم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true

      });

  })
}

function confirmAddExitCar(v){

  axios.get(`/api/makeCarExit?car_id=${v.id}&created=${v.createdExit}&phone=${v.phoneExit}&note=${v.noteExit}`)
  .then(response => {
    showModalAddExitCar.value = false;
    toast.success( "تم اضافة خروجية للسيارة بنجاح ", {
        timeout: 5000,
        position: "bottom-right",
        rtl: true

      });

      getResultsSelect();

  })
  .catch(error => {
    showModalAddExitCar.value = false;

    toast.error("لم التعديل بنجاح", {
        timeout: 2000,
        position: "bottom-right",
        rtl: true

      });

  })
  
}

function checkClientBalance(v){
    if (isFilterActive.value) {
      return;
    }
    const userId = currentClientId.value;
    if (!userId) {
      return;
    }
    const transactionsTotal = Number(calculateTotalFilteredAmount().totalAmount || 0);
    const currentBalance = Number(v || 0) + transactionsTotal;
    const params = new URLSearchParams({
      userId: userId,
      currentBalance: currentBalance,
      from: from.value || "",
      to: to.value || ""
    }).toString();

    axios.get(`/api/checkClientBalance?${params}`)
    .then(response => {
      console.log(response)
      if(response.status==201){
        toast.success( " تم مراجعة الحساب بنجاح  "+ response.data, {
            timeout: 5000,
            position: "bottom-right",
            rtl: true

          });
      }
    })
    .catch(error => {
        console.error(error);
      toast.error( "لم يتم اعادة فحص الحساب  بنجاح ", {
            timeout: 5000,
            position: "bottom-right",
            rtl: true

          });

    })
}

function confirmAddDriving(v){

axios.post(`/api/makeDrivingDocument`,v)
.then(response => {
  showModalShowDriving.value = false;

  window.open(`/api/makeDrivingDocumentPdf?doc_id=${response.data.id}`, '_blank');
})
.catch(error => {
  showModalShowDriving.value = false;

  toast.error("لم التعديل بنجاح", {
      timeout: 2000,
      position: "bottom-right",
      rtl: true

    });

})

}
function getTodayDate() {
  const today = new Date();
  const year = today.getFullYear();
  const month = String(today.getMonth() + 1).padStart(2, '0');
  const day = String(today.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}


function shouldShowCar(car) {
  if (!car) {
    return false;
  }
  if (car.results == 2) {
    return showComplatedCars.value;
  }
  return true;
}

const mergedData = computed(() => {
  if (!isDataLoaded.value || !laravelData.value) return [];
  
  try {
    const cars = laravelData.value.data || [];
    const transactions = laravelData.value.transactions || [];
    
    // تجهيز السيارات والدفعات
    const allItems = [];
    
    // إضافة السيارات مع تواريخها
    if (Array.isArray(cars)) {
      for (let i = 0; i < cars.length; i++) {
        const car = cars[i];
        const normalizedCarNumber = normalizeIdentifier(car?.car_number);
        const normalizedVin = normalizeIdentifier(car?.vin);
        const normalizedIdentifiers = [normalizedCarNumber, normalizedVin].filter(Boolean);
        allItems.push({ 
          type: 'car', 
          data: car,
          date: new Date(car.created_at || car.date || 0),
          id: `car-${car.id || i}`,
          normalizedIdentifiers
        });
      }
    }
    
    // إضافة الدفعات مع تواريخها (إذا كان الفلاغ مفعل)
    if (showPaymentsInTable.value && Array.isArray(transactions) && showComplatedCars.value) {
      const payments = transactions.filter(t => 
        t && t.type === 'out' && Number(t.amount) < 0 && t.is_pay === 1
      );
      
      for (let i = 0; i < payments.length; i++) {
        const payment = payments[i];
        const relatedIdentifiers = extractIdentifiersFromDescription(payment?.description);
        const highlightColor = getHighlightColorForPayment(payment);
        allItems.push({ 
          type: 'payment', 
          data: payment,
          date: new Date(payment.created_at || payment.created || 0),
          id: `payment-${payment.id || i}`,
          relatedIdentifiers,
          highlightColor
        });
      }
    }
    
    // ترتيب حسب التاريخ (الأقدم أولاً)
    allItems.sort((a, b) => a.date - b.date);
    
    // حساب الرصيد المتصل (بسيط جداً)
    let balance = 0;
    let totalSum = 0;
    const merged = [];
    
    for (let i = 0; i < allItems.length; i++) {
      const item = allItems[i];
      
      if (item.type === 'car') {
        const car = item.data;
        const isVisible = shouldShowCar(car);
        
        if (isVisible) {
          // السيارة تزيد الرصيد: (المجموع - الخصم) فقط - بدون طرح المدفوع
          const total = Number(car.total_s) || 0;
          balance += (total); // الرصيد = الإجمالي - الخصم فقط  - discount
          totalSum += (total ); // المجموع التراكمي-   discount
        }
      } else if (item.type === 'payment') {
        // الدفعة قيمتها سالبة أصلاً، نجمعها مباشرة (الدفعات تنزل الرصيد)
        const paymentAmount = Number(item.data.amount) || 0;
        balance += paymentAmount; // نجمع (السالب ينزل الرصيد تلقائياً)
        totalSum += paymentAmount; // المجموع التراكمي
      }
      
      merged.push({
        ...item,
        balance: balance,
        totalSum: totalSum
      });
    }
    
    return merged;
  } catch (error) {
    console.error('❌ Error in mergedData:', error);
    return [];
  }
});

watch(() => props.q, (newQ) => {
  const normalized = newQ ?? '';
  if (normalized !== vinSearchInput.value) {
    vinSearchInput.value = normalized;
  }
});

const debouncedVinSearch = debounce(() => {
  if (!activeVinQuery.value || activeVinQuery.value.length < 2) {
    matchedRowElement.value = null;
    return;
  }
  resetQueryBehaviour();
  applyVinSearchBehavior(laravelData.value?.data || []);
}, 400);

watch(vinSearchInput, () => {
  debouncedVinSearch();
});

watch(matchedRowElement, (el) => {
  if (!el || !shouldAutoScrollToQuery.value || typeof el.scrollIntoView !== 'function') {
    return;
  }
  nextTick(() => {
    el.scrollIntoView({
      behavior: 'smooth',
      block: 'center'
    });
    shouldAutoScrollToQuery.value = false;
  });
});

watch(
  () => showComplatedCars.value,
  () => {
    showPaymentsInTable.value = showComplatedCars.value;
    if (activeVinQuery.value && shouldAutoScrollToQuery.value) {
      nextTick(() => scrollToHighlightedCar());
    }
  }
);

watch(
  () => [laravelData.value?.data?.length, isDataLoaded.value],
  () => {
    if (activeVinQuery.value && activeVinQuery.value.length >= 2 && shouldAutoScrollToQuery.value) {
      nextTick(() => scrollToHighlightedCar());
    }
  }
);


function getImageUrl(name) {
      // Provide the base URL for your images
      return `/public/uploadsResized/${name}`;
    }
function getDownloadUrl(name) {
      // Provide the base URL for downloading images
      return `/public/uploads/${name}`;
    }

const distributedBalance = computed(() => {
  try {
    const paymentsTotal = Number(calculateTotalFilteredAmount().totalAmount || 0);
    console.log(paymentsTotal);
    const carsDiscount = Number(laravelData.value?.cars_discount || 0);
    const carsPaid = Number(laravelData.value?.cars_paid || 0);
    return (paymentsTotal * -1 - carsDiscount) - carsPaid;
  } catch (error) {
    return 0;
  }
});

/** مجموع سعر السيارات التي لم يتم تخريجها (محسوب في الفرونت من البيانات المعروضة) */
const carsTotalPriceWithoutExit = computed(() => {
  const cars = laravelData.value?.data;
  if (!Array.isArray(cars)) return 0;
  const sum = cars
    .filter((car) => !car?.is_exit)
    .reduce((acc, car) => acc + (Number(car?.total_s) || 0), 0);
  return sum.toFixed(0);
});
 



const payment_loading = ref(false);
const selectedCompletedCarsState = ref(true);

const editingPaymentDescriptionId = ref(null);
const paymentDescriptionDraft = ref('');
const paymentDescriptionError = ref('');
const isSavingPaymentDescription = ref(false);
const PAYMENT_DESCRIPTION_MAX = 1000;

function startEditingPaymentDescription(payment) {
  if (!payment || isSavingPaymentDescription.value) {
    return;
  }
  editingPaymentDescriptionId.value = payment.id;
  paymentDescriptionDraft.value = payment.description ?? '';
  paymentDescriptionError.value = '';
}

function cancelEditingPaymentDescription() {
  if (isSavingPaymentDescription.value) {
    return;
  }
  editingPaymentDescriptionId.value = null;
  paymentDescriptionDraft.value = '';
  paymentDescriptionError.value = '';
}

async function savePaymentDescription(payment) {
  if (!payment || editingPaymentDescriptionId.value !== payment.id) {
    return;
  }

  const trimmed = paymentDescriptionDraft.value ? paymentDescriptionDraft.value.trim() : '';

  if (!trimmed) {
    paymentDescriptionError.value = 'الوصف مطلوب';
    return;
  }

  if (trimmed.length > PAYMENT_DESCRIPTION_MAX) {
    paymentDescriptionError.value = `الوصف يجب ألا يتجاوز ${PAYMENT_DESCRIPTION_MAX} حرفًا`;
    return;
  }

  isSavingPaymentDescription.value = true;
  paymentDescriptionError.value = '';

  try {
    await axios.post('/api/updateTransactionDescription', {
      transaction_id: payment.id,
      description: trimmed,
    });

    payment.description = trimmed;
    payment._descriptionUpdated = true;
    setTimeout(() => {
      if (payment) {
        payment._descriptionUpdated = false;
      }
    }, 3000);

    cancelEditingPaymentDescription();
  } catch (error) {
    if (error.response?.data?.errors?.description?.length) {
      paymentDescriptionError.value = error.response.data.errors.description[0];
    } else if (error.response?.data?.message) {
      paymentDescriptionError.value = error.response.data.message;
    } else {
      paymentDescriptionError.value = 'حدث خطأ أثناء حفظ الوصف';
    }
  } finally {
    isSavingPaymentDescription.value = false;
  }
}
</script>

<template>
  <Head :title="props.client?.name || 'التاجر'" />
  <AuthenticatedLayout>
    <ModalAddCarContracts
            :formData="formData"
            :show="showModalAddCarContracts ? true : false"
            @a="confirmAddCarContracts($event)"
            @close="showModalAddCarContracts = false"
            >
        <template #header>
          </template>
    </ModalAddCarContracts>

    <ModalDelCar
      :show="showModalAddPayFromBalanceCar ? true : false"
      :formData="formData"
      @a="confirmAddPayFromBalanceCar($event)"
      @close="showModalAddPayFromBalanceCar = false"
    >
      <template #header>
        <h2 class="mb-5 dark:text-gray-400 text-center">
          هل متأكد من دفع 
          {{ formData.car_type }}
          السيارة ؟
          من الرصيد
        </h2>
      </template>
    </ModalDelCar>

    <ModalDelCar
      :show="showModalDelPayFromBalanceCar ? true : false"
      :formData="formData"
      @a="confirmDelPayFromBalanceCar($event)"
      @close="showModalDelPayFromBalanceCar = false"
    >
      <template #header>
        <h2 class="mb-5 dark:text-gray-400 text-center">
          هل متأكد من اعادة دفعة السيارة
          {{ formData.car_type }}
          للرصيد ؟
        </h2>
      </template>
    </ModalDelCar>

    <ModalEditCarContracts
            :formData="formData"
            :show="showModalEditCarContracts ? true : false"
            @a="confirmEditCarContracts($event)"
            @close="showModalEditCarContracts = false"
            >
        <template #header>
          </template>
    </ModalEditCarContracts>
    <ModalAddExitCar
            :formData="formData"
            :show="showModalAddExitCar ? true : false"
            @a="confirmAddExitCar($event)"
            @close="showModalAddExitCar = false"
            >
        <template #header>
          </template>
    </ModalAddExitCar>
    <ModalShowExitCar
            :formData="formData"
            :show="showModalShowExitCar ? true : false"
            @a="confirmAddExitCar($event)"
            @close="showModalShowExitCar = false"
            >
        <template #header>
          </template>
    </ModalShowExitCar>
    <ModalShowDriving
            :formDriving="formDriving"
            :show="showModalShowDriving ? true : false"
            @a="confirmAddDriving($event)"
            @close="showModalShowDriving = false"
            
            >
        <template #header>
          </template>
    </ModalShowDriving>
    <ModalCarRegistrationDetails
      :show="showModalCarRegistrationDetails"
      :car-id="registrationCarId"
      @close="showModalCarRegistrationDetails = false; registrationCarId = null"
      @updated="getResults()"
    />
    <ModalEditCars
      :formData="formData"
      :show="showModalEditCars ? true : false"
      :client="clients"
      :systemConfig="config"
      :tagOptions="tagOptions"
      @a="confirmUpdateCar($event)"
      @close="showModalEditCars = false"
    >
      <template #header> </template>
    </ModalEditCars>
    <ModalCarExpensesBreakdown
      :show="showModalExpensesBreakdown"
      :car="expensesBreakdownCar"
      mode="sales"
      @close="showModalExpensesBreakdown = false; expensesBreakdownCar = null"
      @saved="onExpensesBreakdownSaved"
    />
    <div
      v-if="showTagManagerModal"
      class="fixed inset-0 z-[10000] bg-black/50 flex items-center justify-center p-4"
      @click.self="closeTagManagerModal"
    >
      <div class="w-full max-w-lg rounded-lg bg-white dark:bg-gray-900 p-4 shadow-xl">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-lg font-semibold dark:text-gray-100">إدارة تاغات السيارة</h3>
          <button class="text-gray-500 hover:text-gray-700 dark:text-gray-300" @click="closeTagManagerModal">✕</button>
        </div>
        <div class="mb-3 text-sm text-gray-600 dark:text-gray-300">
          <span class="font-semibold">السيارة:</span>
          {{ tagModalCar?.car_type }} - {{ tagModalCar?.car_number }}
        </div>
        <div class="flex gap-2 mb-3">
          <select
            v-model="tagModalSelectedTagId"
            class="block w-full border-gray-300 rounded-md shadow-sm dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
            :disabled="tagModalLoading"
          >
            <option value="">اختر تاغ</option>
            <option v-for="tag in availableTagOptionsForModal" :key="tag.id" :value="tag.id">
              {{ tag.name }}
            </option>
          </select>
          <button
            class="px-3 py-2 text-white bg-indigo-600 rounded disabled:opacity-60"
            :disabled="!tagModalSelectedTagId || tagModalLoading"
            @click="addTagFromListModal"
          >
            إضافة
          </button>
        </div>
        <div class="flex flex-wrap gap-2 min-h-[36px]">
          <template v-if="(tagModalCar?.tags || []).length">
            <span
              v-for="tag in (tagModalCar?.tags || [])"
              :key="tag.id || tag.name"
              class="inline-flex items-center gap-2 px-2 py-1 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-100"
            >
              {{ tag.name }}
              <button
                class="text-red-600 font-bold"
                :disabled="tagModalLoading"
                @click="removeTagFromListModal(tag)"
              >
                ×
              </button>
            </span>
          </template>
          <span v-else class="text-sm text-gray-400">لا توجد تاغات</span>
        </div>
      </div>
    </div>
    <ModalAddCarPayment
      :formData="formData"
      :show="showModalAddCarPayment ? true : false"
      @a="confirmAddPayment($event)"
      @close="showModalAddCarPayment = false"
    >
      <template #header> </template>
    </ModalAddCarPayment>

    <ModalDelCar
      :show="showModalDelCar ? true : false"
      :formData="formData"
      @a="confirmDelCar($event)"
      @close="showModalDelCar = false"
    >
      <template #header>
        <h2 class="mb-5 dark:text-gray-400 text-center">
          هل متأكد من حذف السيارة ؟
        </h2>
      </template>
    </ModalDelCar>
    <modal
      :show="showModal ? true : false"
      :data="showModal.toString()"
      @a="method1($event, arg1)"
      @close="showModal = false"
    >
    </modal>
    <div v-if="$page.props.success" >
      <div
        id="alert-2"
        class="p-4 mb-4 bg-red-100 rounded-lg dark:bg-red-200 text-center"
        role="alert"
      >
        <div class="ml-3 text-sm font-medium text-red-700 dark:text-red-800">
          {{ $page.props.success }}
        </div>
      </div>
    </div>
    <div class="py-4" v-if="$page.props.auth.user.type_id==1||$page.props.auth.user.type_id==6">
      <div class="max-w-9xl mx-auto sm:px-6 lg:px-8">
        <!-- Toolbar: client + VIN search -->
        <div class="mb-4 flex flex-col gap-3 rounded-xl border border-slate-700/80 bg-slate-900/70 p-3 shadow-sm sm:flex-row sm:items-center sm:justify-between print:hidden">
          <div class="min-w-0">
            <p class="text-[11px] font-medium uppercase tracking-wide text-slate-400">التاجر</p>
            <h2 class="truncate text-lg font-semibold text-slate-100">
              {{ props.client?.name || '—' }}
            </h2>
          </div>
          <div class="flex w-full flex-col gap-2 sm:max-w-md sm:flex-1 lg:max-w-lg">
            <label for="vin-search-input" class="sr-only">بحث برقم الشاصي</label>
            <div class="relative">
              <div class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3">
                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z" />
                </svg>
              </div>
              <input
                id="vin-search-input"
                v-model="vinSearchInput"
                type="search"
                autocomplete="off"
                spellcheck="false"
                enterkeyhint="search"
                class="block w-full rounded-lg border border-slate-600 bg-slate-950/80 py-2.5 pe-10 ps-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/40"
                placeholder="بحث برقم الشاصي أو رقم السيارة"
                @keydown.enter.prevent="focusVinSearchResult"
              />
              <button
                v-if="vinSearchInput"
                type="button"
                class="absolute inset-y-0 end-0 flex items-center pe-3 text-slate-400 hover:text-slate-200"
                aria-label="مسح البحث"
                @click="clearVinSearch"
              >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
            <p v-if="vinSearchStatusText" class="text-xs text-slate-400">
              {{ vinSearchStatusText }}
            </p>
          </div>
          <Link
            v-if="props.client?.has_internal_sales"
            :href="`/internalSales/${currentClientId}`"
            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-violet-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-violet-500"
          >
            المبيعات الداخلية
          </Link>
          <button
            v-if="Number(props.config?.najoom_client_id) === Number(props.client_id)"
            @click="najoomCheckOpen ? (najoomCheckOpen = false) : checkNajoom()"
            :class="najoomCheckOpen ? 'bg-teal-700' : 'bg-teal-600 hover:bg-teal-500'"
            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-medium text-white"
          >
            {{ najoomCheckOpen ? 'إغلاق نجوم' : 'تشيك نجوم' }}
          </button>
        </div>
      </div>

      <!-- Najoom Check Panel -->
      <div
        v-if="Number(props.config?.najoom_client_id) === Number(props.client_id) && najoomCheckOpen"
        class="max-w-9xl mx-auto sm:px-6 lg:px-8 px-4 pb-4 dark:bg-gray-900"
      >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow divide-y divide-gray-100 dark:divide-gray-700">

          <!-- شريط العنوان -->
          <div class="flex items-center justify-between px-4 py-3">
            <div class="flex items-center gap-3 text-sm text-gray-500 dark:text-gray-400">
              <span v-if="!najoomCheckLoading" class="font-medium text-gray-700 dark:text-gray-200">
                الكل: {{ najoomTotalMatched }}
              </span>
              <span v-if="!najoomCheckLoading && najoomMisassigned.length" class="text-red-600 dark:text-red-400">تعارض: {{ najoomMisassigned.length }}</span>
              <span v-if="!najoomCheckLoading && najoomCheckResults.length" class="text-amber-600 dark:text-amber-400">ناقصة: {{ najoomCheckResults.length }}</span>
              <span v-if="!najoomCheckLoading && najoomConfirmed.length" class="text-green-600 dark:text-green-400">موافقة: {{ najoomConfirmed.length }}</span>
            </div>
            <button
              @click="checkNajoom"
              :disabled="najoomCheckLoading"
              class="px-3 py-1.5 text-xs rounded bg-teal-600 text-white hover:bg-teal-500 disabled:opacity-50"
            >{{ najoomCheckLoading ? '...' : 'تحديث' }}</button>
          </div>

          <div v-if="najoomCheckLoading" class="text-center py-6 text-gray-400 text-sm">جاري التحميل...</div>

          <!-- قسم التعارض -->
          <div v-if="!najoomCheckLoading && najoomMisassigned.length">
            <button
              @click="najoomShowMisassigned = !najoomShowMisassigned"
              class="w-full flex items-center justify-between px-4 py-2.5 text-sm font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20"
            >
              <span>مسجلة بحساب آخر ({{ najoomMisassigned.length }})</span>
              <span class="text-xs text-gray-400">{{ najoomShowMisassigned ? '▲ إخفاء' : '▼ إظهار' }}</span>
            </button>
            <div v-if="najoomShowMisassigned" class="overflow-x-auto px-4 pb-3">
              <table class="w-full text-sm text-right border-collapse">
                <thead>
                  <tr class="bg-red-50 dark:bg-red-900/30 text-gray-600 dark:text-gray-300 text-xs">
                    <th class="px-3 py-1.5 border border-red-200 dark:border-red-800">VIN</th>
                    <th class="px-3 py-1.5 border border-red-200 dark:border-red-800">النوع</th>
                    <th class="px-3 py-1.5 border border-red-200 dark:border-red-800">السنة</th>
                    <th class="px-3 py-1.5 border border-red-200 dark:border-red-800">المستلم</th>
                    <th class="px-3 py-1.5 border border-red-200 dark:border-red-800">الحساب الحالي</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="v in najoomMisassigned" :key="v.vin">
                    <td class="px-3 py-1.5 border border-red-100 dark:border-red-900 font-mono text-xs text-gray-800 dark:text-gray-200">{{ v.vin }}</td>
                    <td class="px-3 py-1.5 border border-red-100 dark:border-red-900 text-gray-800 dark:text-gray-200">{{ v.make }} {{ v.model }}</td>
                    <td class="px-3 py-1.5 border border-red-100 dark:border-red-900 text-gray-800 dark:text-gray-200">{{ v.year }}</td>
                    <td class="px-3 py-1.5 border border-red-100 dark:border-red-900 text-gray-800 dark:text-gray-200">{{ v.consignee_name }}</td>
                    <td class="px-3 py-1.5 border border-red-100 dark:border-red-900 font-semibold text-red-700 dark:text-red-400">{{ v.wrong_client }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- قسم الناقصة -->
          <div v-if="!najoomCheckLoading && najoomCheckResults.length">
            <button
              @click="najoomShowMissing = !najoomShowMissing"
              class="w-full flex items-center justify-between px-4 py-2.5 text-sm font-semibold text-amber-700 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-900/20"
            >
              <span>غير مستوردة ({{ najoomCheckResults.length }})</span>
              <div class="flex items-center gap-3">
                <button
                  v-if="najoomShowMissing"
                  @click.stop="importSelectedNajoom"
                  :disabled="najoomImporting || najoomSelectedVins.length === 0"
                  class="px-3 py-1 rounded bg-blue-600 text-white text-xs hover:bg-blue-500 disabled:opacity-40 font-normal"
                >{{ najoomImporting ? '...' : `استيراد المحدد (${najoomSelectedVins.length})` }}</button>
                <span class="text-xs text-gray-400">{{ najoomShowMissing ? '▲ إخفاء' : '▼ إظهار' }}</span>
              </div>
            </button>
            <div v-if="najoomShowMissing" class="overflow-x-auto px-4 pb-3">
              <table class="w-full text-sm text-right border-collapse">
                <thead>
                  <tr class="bg-amber-50 dark:bg-amber-900/20 text-gray-600 dark:text-gray-300 text-xs">
                    <th class="px-3 py-1.5 border border-amber-200 dark:border-amber-800 text-center">
                      <input type="checkbox" :checked="najoomAllSelected" @change="najoomToggleAll" class="rounded" />
                    </th>
                    <th class="px-3 py-1.5 border border-amber-200 dark:border-amber-800">VIN</th>
                    <th class="px-3 py-1.5 border border-amber-200 dark:border-amber-800">النوع</th>
                    <th class="px-3 py-1.5 border border-amber-200 dark:border-amber-800">السنة</th>
                    <th class="px-3 py-1.5 border border-amber-200 dark:border-amber-800">المستلم</th>
                    <th class="px-3 py-1.5 border border-amber-200 dark:border-amber-800">الحالة</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="vehicle in najoomCheckResults"
                    :key="vehicle.vin"
                    :class="najoomSelectedVins.includes(vehicle.vin) ? 'bg-blue-50 dark:bg-blue-900/30' : 'bg-white dark:bg-gray-800'"
                    class="cursor-pointer hover:bg-blue-50 dark:hover:bg-blue-900/20"
                    @click="najoomToggleVin(vehicle.vin)"
                  >
                    <td class="px-3 py-1.5 border border-amber-100 dark:border-amber-900 text-center" @click.stop>
                      <input type="checkbox" :checked="najoomSelectedVins.includes(vehicle.vin)" @change="najoomToggleVin(vehicle.vin)" class="rounded" />
                    </td>
                    <td class="px-3 py-1.5 border border-amber-100 dark:border-amber-900 font-mono text-xs text-gray-800 dark:text-gray-200">{{ vehicle.vin }}</td>
                    <td class="px-3 py-1.5 border border-amber-100 dark:border-amber-900 text-gray-800 dark:text-gray-200">{{ vehicle.make }} {{ vehicle.model }}</td>
                    <td class="px-3 py-1.5 border border-amber-100 dark:border-amber-900 text-gray-800 dark:text-gray-200">{{ vehicle.year }}</td>
                    <td class="px-3 py-1.5 border border-amber-100 dark:border-amber-900 text-gray-800 dark:text-gray-200">{{ vehicle.consignee_name }}</td>
                    <td class="px-3 py-1.5 border border-amber-100 dark:border-amber-900 text-gray-800 dark:text-gray-200">{{ vehicle.status }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- قسم موافقة التسليم -->
          <div v-if="!najoomCheckLoading && najoomConfirmed.length">
            <button
              @click="najoomShowConfirmed = !najoomShowConfirmed"
              class="w-full flex items-center justify-between px-4 py-2.5 text-sm font-semibold text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20"
            >
              <span>موافقة التسليم ({{ najoomConfirmed.length }})</span>
              <span class="text-xs text-gray-400">{{ najoomShowConfirmed ? '▲ إخفاء' : '▼ إظهار' }}</span>
            </button>
            <div v-if="najoomShowConfirmed" class="overflow-x-auto px-4 pb-3">
              <table class="w-full text-sm text-right border-collapse">
                <thead>
                  <tr class="bg-green-50 dark:bg-green-900/20 text-gray-600 dark:text-gray-300 text-xs">
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">VIN</th>
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">النوع</th>
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">السنة</th>
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">المستلم</th>
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">تاريخ الموافقة</th>
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">ملاحظة</th>
                    <th class="px-3 py-1.5 border border-green-200 dark:border-green-800">المرفقات</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="v in najoomConfirmed" :key="v.vin" class="bg-white dark:bg-gray-800">
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900 font-mono text-xs text-gray-800 dark:text-gray-200">{{ v.vin }}</td>
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900 text-gray-800 dark:text-gray-200">{{ v.make }} {{ v.model }}</td>
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900 text-gray-800 dark:text-gray-200">{{ v.year }}</td>
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900 text-gray-800 dark:text-gray-200">{{ v.consignee_name }}</td>
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900 text-gray-800 dark:text-gray-200">{{ v.delivery_approved_at }}</td>
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900 text-gray-500 dark:text-gray-400 text-xs">{{ v.delivery_approval_note }}</td>
                    <td class="px-3 py-1.5 border border-green-100 dark:border-green-900">
                      <div class="flex flex-wrap gap-1">
                        <a
                          v-for="att in (v.attachments || [])"
                          :key="att.id"
                          :href="att.url"
                          target="_blank"
                          class="inline-block rounded border border-green-300 dark:border-green-700 px-2 py-0.5 text-xs text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/30"
                        >{{ att.original_name }}</a>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- كل شي تمام -->
          <div v-if="!najoomCheckLoading && !najoomCheckResults.length && !najoomMisassigned.length && !najoomConfirmed.length" class="text-center py-6 text-gray-400 text-sm">
            لا توجد نتائج
          </div>

        </div>
      </div>
      <div class="max-w-9xl mx-auto sm:px-6 lg:px-8 p-6 dark:bg-gray-900">
        <div class="overflow-hidden shadow-sm sm:rounded-lg">
          <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2 lg:gap-1">
            <div class="pr-4">
              <InputLabel
                class="mb-1"
                for="invoice_number"
                :value="$t('Account')"
              />
              <select
                @change="getResultsSelect()"
                v-model="client_Select"
                id="default"
                class="pr-8 border border-gray-300 text-gray-900 mb-6 text-sm rounded-lg focus:ring-red-500 focus:border-red-500 block w-full p-2.5 dark:border-gray-400 dark:placeholder-gray-400 dark:text-gray-600 dark:focus:ring-red-500 dark:focus:border-red-500"
              >
                <option value="undefined" disabled>
                  {{ $t("selectCustomer") }}
                </option>
                <template v-for="(user, index) in clients" :key="index">
                <option
                  v-if="user.wallet.balance > 0 || user.id ==client_Select"
                  :value="user.id">
                  {{ user.name }}
                </option>
              </template>
              </select>
            </div>
            <div>
              <div class="mb-4 mr-5">
                <InputLabel for="filters" value="خيارات العرض" class="mb-2" />
                <div class="p-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800">
                  <!-- فلتر السيارات المكتملة -->
                  <div class="flex items-center justify-between">
                    <label for="switch-completed" class="text-sm font-medium text-gray-700 dark:text-gray-300">
                       السيارات المكتملة
                    </label>
                    <label class="relative inline-flex items-center cursor-pointer">
                      <input 
                        type="checkbox" 
                        id="switch-completed"
                        @change="showComplatedCars = !showComplatedCars" 
                        :checked="!showComplatedCars" 
                        class="sr-only peer"
                      >
                      <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-blue-300 dark:peer-focus:ring-blue-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-blue-600"></div>
                    </label>
                </div>
                  
              </div>
            </div>
            </div>
            <div class="px-2 flex flex-col justify-end">
              <div class="mb-4">
                <InputLabel for="from" :value="$t('from_date')" />
                <TextInput
                  id="from"
                  type="date"
                  class="mt-1 block w-full"
                  v-model="from"
                />
              </div>
            </div>
            <div class="px-2 flex flex-col justify-end">
              <div class="mb-4">
                <InputLabel for="to" :value="$t('to_date')" />
                <TextInput
                  id="to"
                  type="date"
                  class="mt-1 block w-full"
                  v-model="to"
                />
              </div>
            </div>
            <div class="mb-4 mr-5 print:hidden flex flex-col gap-2">
              <InputLabel for="pay" value="فلترة" />
              <button
                @click.prevent="getResults(1, false)"
                class="w-full px-6 py-2 mt-1 font-bold text-white bg-gray-500 rounded"
              >
                <span>فلترة</span>
              </button>
            </div>
            <div class="mb-4 mr-5 print:hidden flex flex-col gap-2">
              <InputLabel for="pay" value="طباعة" />
              <a
                :href="`/api/getIndexAccountsSelas?user_id=${client_Select}&from=${from}&to=${to}&tag=${filterTag || ''}&print=1&showComplatedCars=${ showComplatedCars ? 0:1}`"
                target="_blank"
                class="w-full px-6 py-2 mt-1 font-bold text-white bg-orange-500 rounded block text-center"
              >
                <span>طباعة</span>
              </a>
            </div>
            <div class="mb-4 mr-5 print:hidden flex flex-col gap-2">
              <InputLabel for="pay" value="طباعة" />
              <a
                :href="`/api/getIndexAccountsSelas?user_id=${client_Select}&from=${from}&to=${to}&tag=${filterTag || ''}&print=1&printExcel=1&showComplatedCars=${ showComplatedCars ? 0:1}`"
                target="_blank"
                class="w-full px-6 py-2 mt-1 font-bold text-white bg-green-500 rounded block text-center"
              >
                <span>Excel</span>
              </a>
            </div>
            <div className="mb-4  mr-5">
              <InputLabel for="car_total" value="مجموع السيارات" />
              <TextInput
                id="car_total"
                type="text"
                class="mt-1 block w-full"
                :value="laravelData.car_total"
                disabled
              />
            </div>

            <div className="mb-4  mr-5">
              <InputLabel for="cars_sum" :value="$t('Total_in_dollars')+' جمرك ' " />
              <TextInput
                id="cars_sum"
                type="text"
                class="mt-1 block w-full"
                :value="laravelData?.cars_sum"
                disabled
              />
            </div>
            <div className="mb-4  mr-5">
              <InputLabel for="cars_paid" value="مجموع المدفوع  جمرك بالدولار" />
              <TextInput
                id="cars_paid"
                type="number"
                class="mt-1 block w-full"
                :value="Number(laravelData?.cars_paid) || 0"
                disabled
              />
            </div>
            <div className="mb-4  mr-5">
              <InputLabel for="cars_discount" value="مجموع الخصومات  جمرك بالدولار" />
              <TextInput
                id="cars_discount"
                type="text"
                class="mt-1 block w-full"
                :value="laravelData?.cars_discount"
                disabled
              />
            </div>
           
            <div className="mb-4  mr-5">
              <InputLabel for="cars_need_paid" value="  الرصيد بالدولار" />
              <TextInput
                id="cars_need_paid"
                type="number"
                class="mt-1 block w-full"
                :value="((calculateTotalFilteredAmount().totalAmount)*-1)-(laravelData?.cars_sum)"
                disabled
              />
            </div>
       
            <div className="mb-4  mr-5 print:hidden"   v-if="((calculateTotalFilteredAmount().totalAmount)*-1)-(laravelData?.cars_sum) !=0">
              <InputLabel for="pay" value="اضافة دفعة" />
              <button
                @click.prevent="showAddPaymentTotal()"
                v-if="!showPaymentForm"
                :disabled="isLoading"
                class="px-6 mb-6 py-2 mt-1 font-bold text-white bg-green-500 rounded"
                style="width: 100%">
                <span>اضافة دفعة</span>
              </button>
              <button
                @click.prevent="hideAddPaymentTotal()"
                v-if="showPaymentForm"
                :disabled="isLoading"
                class="px-6 mb-6 py-2 mt-1 font-bold text-white bg-pink-500 rounded"
                style="width: 100%">
                <span>اخفاء دفعة</span>
              </button>
            </div>
            <div className="mb-4  mr-5 print:hidden" >
              <InputLabel for="pay" value="عرض الدفعات" />
              <button
                @click.prevent="showTransactionsDiv()"
                v-if="!showTransactions"
                :disabled="isLoading"
                class="px-6 mb-6 py-2 mt-1 font-bold text-white bg-purple-500 rounded"
                style="width: 100%">
                <span>عرض الدفعات</span>
              </button>
              <button
                @click.prevent="hideTransactionsDiv()"
                v-if="showTransactions"
                class="px-6 mb-6 py-2 mt-1 font-bold text-white bg-pink-500 rounded"
                style="width: 100%">
                <span>اخفاء الدفعات</span>
              </button>
            </div>
            <div className="mb-4 mr-5">
              <InputLabel for="client_phone" value="رقم هاتف الزبون" />
              <TextInput
                id="client_phone"
                type="text"
                :class="[
                  'mt-1 block w-full border rounded',
                  isClientPhoneTooLong
                    ? 'border-red-500 focus:border-red-500 focus:ring-red-400'
                    : 'border-gray-300 focus:border-indigo-500 focus:ring-indigo-200'
                ]"
                v-model="clientPhone"
                :disabled="isSavingPhone"
              />
              <p v-if="isClientPhoneTooLong" class="text-xs text-red-500 mt-1">
                الرقم يجب ألا يتجاوز 10 أرقام.
              </p>
              <p v-if="isSavingPhone" class="text-xs text-gray-500 mt-1">
                جاري حفظ رقم الهاتف...
              </p>
            </div>
            <div className="mb-4  mr-5">
              <InputLabel for="cars_need_paid" value="الرصيد غير موزع بالدولار" />
              <TextInput
                id="cars_need_paid"
                type="number"
                class="mt-1 block w-full"
               
                :value="distributedBalance || 0"
              />
            </div>

      

            <div className="mb-4  mr-5">
              <InputLabel
                for="contract_total"
                value="العقود المنجزة"
              />
              <TextInput
                id="contract_total"
                type="text"
                class="mt-1 block w-full"
                :value="laravelData.contract_total"
                disabled
              />
            </div>
            <div className="mb-4  mr-5">
              <InputLabel
                for="exit_car_total"
                value="الخروجيات المنجزة"
              />
              <TextInput
                id="exit_car_total"
                type="text"
                class="mt-1 block w-full"
                :value="laravelData.exit_car_total"
                disabled
              />
            </div>
            <div className="mb-4  mr-5">
              <InputLabel for="cars_paid" value="مجموع الدين عقود بالدولار" />
              <TextInput
                id="cars_paid"
                type="number"
                class="mt-1 block w-full"
                :value="laravelData?.contract_total_debit_Dollar"
                disabled
              />
            </div>
            <div className="mb-4  mr-5">
              <InputLabel for="cars_total_without_exit" value="مجموع السيارات بدون خروجية" />
              <TextInput
                id="cars_total_without_exit"
                type="text"
                class="mt-1 block w-full"
                :value="carsTotalPriceWithoutExit"
                disabled
              />
            </div>
            <div class="px-2 flex flex-col justify-end">
              <div class="mb-4">
                <InputLabel for="tag_filter" value="فلتر التاغ" />
                <select
                  id="tag_filter"
                  v-model="filterTag"
                  @change="getResults(1, false)"
                  class="mt-1 block w-full border-gray-300 rounded-md shadow-sm dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                >
                  <option value="">كل التاغات</option>
                  <option v-for="tag in tagOptions" :key="tag.id" :value="tag.id">{{ tag.name }}</option>
                </select>
              </div>
            </div>
          </div>
          <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2 lg:gap-1" v-if="showPaymentForm">
            <div className="mb-4  mr-5">
              <InputLabel
                for="percentage"
                value=" المبلغ بالدولار المراد دفعه"
              />
              <TextInput
                id="percentage"
                type="number"
                @input="calculateAmount"
                class="mt-1 block w-full"
                v-model="amount"
              />
            </div>

            <div className="mb-4  mr-5">
              <InputLabel
                for="discount"
                value="ملاحظة"
              />
              <TextInput
                id="discount"
                type="text"
                class="mt-1 block w-full"
                v-model="note"
              />
            </div>
            <div className="mb-4  mr-5 print:hidden">
              <InputLabel for="pay" value="تأكيد الدفع" />
              <button
                @click.prevent="confirmAddPaymentTotal(amount, client_Select,note)"
                :disabled="isLoading"
                class="px-6 mb-6 py-2 mt-1 font-bold text-white bg-green-500 rounded"
                style="width: 100%"
              >
                <span v-if="showErorrAmount">يرجى مراجعة المبلغ ل</span>
                <span v-if="!isLoading">دفع</span>
                <span v-else>جاري الطباعة...</span>
              </button>
            </div>
          </div>
          <div class="relative overflow-x-auto shadow-md sm:rounded-lg mt-4 mb-5"  v-if="showTransactions">
                  <table class="w-full text-sm text-right text-gray-500 dark:text-gray-200 dark:text-gray-400 text-center">
                  <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400 text-center" >
                  <tr  class="bg-rose-500 text-gray-100 rounded-l-lg mb-2 sm:mb-0">
                    <th className="px-1 py-2 text-base">#</th>
                    <th className="px-1 py-2 text-base">no</th>
                    <th className="px-1 py-2 text-base">{{$t('date')}}</th>
                    <th className="px-1 py-2 text-base">{{$t('description')}}</th>
                    <th className="px-1 py-2 text-base">{{$t('amount')}}</th>
                    <th
                      scope="col"
                      class="px-1 py-2 text-base print:hidden"
                      style="width: 250px"
                    >
                      {{ $t("execute") }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr class="text-center px-4 py-2 border dark:border-gray-800 dark:text-gray-200" >
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200"> 
                    <a  target="_blank"
                    style="display: inline-flex;"
                    :href="`/api/getIndexAccountsSelas?user_id=${laravelData.client.id}&from=${from}&to=${to}&print=4`"
                    tabIndex="1"
                    class="px-4 py-1  text-white  m-1 bg-blue-500 rounded"
                    >
                    جميع الدفعات
                    <print />
                    </a>
            
                     </td>
                   
                  </tr>
                  <template  v-for="user in (laravelData?.transactions || [])" :key="user.id">
                  <tr class="text-center" v-if="user.type=='out' && user.amount < 0 && user.is_pay == 1 ">
                  <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200">{{ indexs++ }}</td>
                  <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200">{{ user.id }}</td>
                  <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200">{{ formatBaghdadTimestamp(user.created_at) }}</td>
                  <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200 align-top">
                    <div v-if="editingPaymentDescriptionId === user.id" class="space-y-2 text-right">
                      <textarea
                        v-model="paymentDescriptionDraft"
                        class="w-full rounded border border-gray-300 dark:border-gray-700 dark:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm leading-6 p-2"
                        rows="3"
                        :maxlength="PAYMENT_DESCRIPTION_MAX"
                        placeholder="اكتب الوصف الجديد هنا"
                      ></textarea>
                      <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                        <span>الحد الأقصى {{ PAYMENT_DESCRIPTION_MAX }} حرفًا</span>
                        <span :class="paymentDescriptionDraft.length > PAYMENT_DESCRIPTION_MAX ? 'text-red-500' : ''">
                          {{ paymentDescriptionDraft.length }}/{{ PAYMENT_DESCRIPTION_MAX }}
                        </span>
                      </div>
                      <p v-if="paymentDescriptionError" class="text-xs text-red-500">{{ paymentDescriptionError }}</p>
                      <div class="flex justify-end gap-2">
                        <button
                          type="button"
                          class="px-3 py-1 text-sm font-semibold rounded bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-200"
                          @click="cancelEditingPaymentDescription"
                          :disabled="isSavingPaymentDescription"
                        >
                          إلغاء
                        </button>
                        <button
                          type="button"
                          class="px-3 py-1 text-sm font-semibold text-white bg-green-600 rounded disabled:opacity-70"
                          @click="savePaymentDescription(user)"
                          :disabled="isSavingPaymentDescription"
                        >
                          <span v-if="isSavingPaymentDescription">جارٍ الحفظ...</span>
                          <span v-else>حفظ</span>
                        </button>
                      </div>
                    </div>
                    <div v-else class="space-y-1 text-right">
                      <span class="block whitespace-pre-line leading-6">{{ user.description }}</span>
                      <span py-1 text-white bg-blue-500 rounded-md focus:outline-none disabled:opacity-60
                        v-if="user._descriptionUpdated"
                        class="inline-flex items-center text-xs font-semibold text-green-600"
                      >
                        تم التحديث
                      </span>
                    </div>
                  </td>
                  <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200">{{ user.amount*-1  }}</td>
                  <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200 space-x-1 space-x-reverse">  
                    <button
                      class="px-4 py-2  text-white bg-blue-500 rounded-md focus:outline-none disabled:opacity-60"
                      title="تعديل الوصف"
                      @click="startEditingPaymentDescription(user)"
                      :disabled="isSavingPaymentDescription && editingPaymentDescriptionId === user.id"
                    >
                      <edit class="w-4 h-4" />
                    </button>
                    <a v-if="user.type =='out' && user.amount<0" target="_blank"
                    style="display: inline-flex;"
                    :href="`/api/getIndexAccountsSelas?user_id=${laravelData.client.id}&from=${from}&to=${to}&print=2&transactions_id=${user.id}`"
                    tabIndex="1"
                    class="px-4 py-1  text-white  m-1 bg-green-500 rounded"
                    >
                    <print />
                    </a>
            
                    <!-- <button
                      tabIndex="1"
                      class="px-1 py-1  text-white mx-1 bg-orange-500 rounded"
                      @click="openModalDelClient(user)"
                    >
                      <trash />
                    </button> -->
                  </td>
                  </tr>
                  </template>
                  <tr class="text-center px-4 py-2 border dark:border-gray-800 dark:text-gray-200" >
                    <td>مجموع الخصومات</td>
                    <td>{{ laravelData?.cars_discount }}</td>
                    <td>مجموع الدفعات</td>
                    <td className="px-4 py-2 border dark:border-gray-800 dark:text-gray-200"> 
                      {{ ((calculateTotalFilteredAmount().totalAmount)*-1)}}
                     </td>
                     <td>النتاتج : {{ ((calculateTotalFilteredAmount().totalAmount)*-1)-parseInt(laravelData?.cars_discount) }}</td>

                  </tr>
                </tbody>
              </table>
          </div>
          <div>
            <!-- Loading State -->
            <div v-if="!isDataLoaded" class="text-center py-10">
              <div class="inline-block animate-spin rounded-full h-12 w-12 border-b-2 border-blue-500"></div>
              <p class="mt-4 text-gray-600 dark:text-gray-400">جاري تحميل البيانات...</p>
            </div>
            
            <div v-else class="relative overflow-x-auto shadow-md sm:rounded-lg">
              <table
                class="w-full text-sm text-right text-gray-500 dark:text-gray-200 dark:text-gray-400 text-center"
              >
                <thead
                  class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400 text-center"
                >
                  <tr class="rounded-l-lg mb-2 sm:mb-0">
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("no") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("car_type") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("year") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("color") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("vin") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("car_number") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("dinar") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("dolar_price") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base print:hidden">
                      {{ $t("dolar_custom") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base print:hidden">
                      {{ $t("note") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base print:hidden">
                     جمرك منفست 
                    </th>
                    <th scope="col" class="px-1 py-2 text-base print:hidden">
                     خصم مباشر 
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("shipping_dolar") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("coc_dolar") }}
                    </th>
                    <th v-if="$page.props.showContainerOpen" scope="col" class="px-1 py-2 text-base">
                      {{ $t("container_open") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("checkout") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("expenses") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      نقل بري
                    </th>


                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("total") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("paid") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("discount") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base bg-gradient-to-r from-blue-500 to-indigo-500 text-white dark:from-blue-600 dark:to-indigo-600">
                      الرصيد
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      {{ $t("date") }}
                    </th>
                    <th scope="col" class="px-1 py-2 text-base">
                      التاغات
                    </th>

                    <th
                      scope="col"
                      class="px-1 py-2 text-base print:hidden"
                      style="width:250px"
                    >
                      {{ $t("execute") }}
                    </th>
                    <th
                      scope="col"
                      class="px-1 py-2 text-base print:hidden"
                      style="width:100px"
                    >
                      تخزين
                    </th>
                    <th
                      scope="col"
                      class="px-1 py-2 text-base print:hidden"
                      style="width:120px"
                    >
                      الرصيد
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(item, i) in mergedData" :key="item.id">
                  <!-- صف السيارة -->
                  <tr
                    v-if="item.type === 'car'"
                    v-show="shouldShowCar(item.data)"
                    :class="[
                      {
                      'bg-red-100 dark:bg-red-900': item.data.results == 0,
                      'bg-red-100 dark:bg-red-900': item.data.results == 1,
                      'bg-green-200 dark:bg-green-800 border-green-400 dark:border-green-600': item.data.results == 2,
                      },
                      isCarReferencedByPayment(item)
                        ? 'ring-2 ring-inset'
                        : ''
                    ,
                      matchesCarQuery(item.data) ? 'query-highlight-row' : ''
                    ]"
                    :data-car-match="matchesCarQuery(item.data) ? 'true' : null"
                    :ref="el => setMatchedRowRef(el, item.data)"
                    :style="getCarHighlightStyle(item)"
                    class="border-b dark:bg-gray-900 dark:border-gray-900 hover:bg-gray-50 dark:hover:bg-gray-600"
                  >
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ i + 1 }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.car_type }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.year }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.car_color }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.vin }}
                      <span
                        v-if="item.data.vin && najoomConfirmedVins.has(item.data.vin.toUpperCase())"
                        class="inline-block mr-1 px-1.5 py-0.5 rounded text-xs font-semibold bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-400"
                        title="موافقة التسليم من نجوم"
                      >✓ نجوم</span>
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.car_number }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.dinar_s }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.dolar_price_s }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 print:hidden"
                    >
                      {{ ((item.data.dinar_s/item.data.dolar_price_s)*100)?.toFixed(0)||0 }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 print:hidden"
                    >
                      {{ item.data.note }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 print:hidden"
                    >
                      {{ manifestCustomsAmount(item.data.dinar_s, item.data) }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 print:hidden"
                    >
                      {{ directDiscountAmount(item.data.dinar_s, item.data.dolar_price_s, item.data) }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.shipping_dolar_s }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.coc_dolar_s }}
                    </td>
                    <td
                      v-if="$page.props.showContainerOpen"
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.container_open_s }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.checkout_s }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 cursor-pointer text-indigo-600 dark:text-indigo-300 font-semibold hover:bg-indigo-50 dark:hover:bg-indigo-900/30 underline"
                      title="اضغط لتفصيل المصاريف"
                      @click="openExpensesBreakdown(item.data)"
                    >
                      {{ item.data.expenses_s }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.land_shipping_s }}
                    </td>
                    
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ (Number(item.data.total_s) || 0).toFixed(0) }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      ${{ (item.data.paid || 0).toLocaleString('en-US') }}
                    </td>
                    <td className="border dark:border-gray-800 text-center px-1 py-2 ">{{ item.data.discount}}</td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 font-bold"
                      :class="{
                        'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200': item.totalSum > 0,
                        'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200': item.totalSum <= 0
                      }"
                    >
                      {{ item.totalSum?.toFixed(0) || 0 }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1"
                    >
                      {{ item.data.date }}
                    </td>
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-1 cursor-pointer hover:bg-indigo-50 dark:hover:bg-indigo-900/20"
                      title="اضغط لإدارة التاغات"
                      @click="openTagManagerModal(item.data)"
                    >
                      <div v-if="(item.data.tags || []).length" class="flex flex-wrap justify-center gap-1">
                        <span
                          v-for="tag in (item.data.tags || [])"
                          :key="tag.id || tag.name"
                          class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-100"
                        >
                          {{ tag.name }}
                        </span>
                      </div>
                      <span v-else class="text-gray-400">-</span>
                    </td>
                    <td
                      className="border dark:border-gray-800 text-start px-2 py-1 print:hidden"
                    >
                      <button
                        v-if="getCarVinForContract(item.data) && !carHasRegistration(item.data)"
                        type="button"
                        tabIndex="1"
                        class="px-1 py-1 text-white mx-1 bg-indigo-700 rounded text-xs font-bold inline-flex items-center"
                        title="عقد تسجيل Egribest"
                        @click="openEgribestContract(item.data)"
                      >
                        عقد
                      </button>
                      <button
                        tabIndex="1"
                        
                        class="px-1 py-1  text-white mx-1 bg-slate-500 rounded"
                        @click="openModalEditCars(item.data)"
                      >
                        <edit />
                      </button>
                      <button
                        tabIndex="1"
                        
                        class="px-1 py-1  text-white mx-1 bg-orange-500 rounded"
                        @click="openModalDelCar(item.data)"
                      >
                        <trash />
                      </button>
                      <button
                        v-if="item.data.total_s != (item.data.paid+ item.data.discount)"
                        tabIndex="1"
                        class="px-1 py-1  text-white mx-1 bg-green-500 rounded"
                        @click="openAddCarPayment(item.data)"
                      >
                        <pay />
                      </button>
                      <button
                        v-if="(item.data.contract?.price != item.data.contract?.paid) || (item.data.contract?.price_dinar != item.data.contract?.paid_dinar)"
                        tabIndex="1"
                        class="px-1 py-1  text-white mx-1 bg-pink-500 rounded"
                        @click="openModalEditCarContracts(item.data)"
                      >
                        <pay />
                      </button>
                      <button
                      v-if="!item.data.contract"
                        tabIndex="1"
                        class="px-1 py-1  text-white mx-1 bg-yellow-500 rounded"
                        @click="openModalAddCarContracts(item.data)"
                      >
                        <newContracts />
                      </button>

                      <button
                        tabIndex="1"
                        class="px-1 py-1  text-white mx-1 bg-red-500 rounded"
                        v-if="!item.data.is_exit"
                        @click="openModalAddExitCar(item.data)"
                      >
                        <exit />
                      </button>
                      <button
                        tabIndex="1"
                        class="px-1 py-1  text-white mx-1 bg-blue-500 rounded"
                        v-if="item.data.is_exit"
                        @click="openModalShowExitCar(item.data)"

                      >
                        <show />
                      </button>
                      <button
                        tabIndex="1"
                        class="px-1 py-1  text-white mx-1 bg-violet-500 rounded"
                        @click="openModalShowDriving(item.data)"

                      >
                        <document />
                      </button>
                      <div
                        v-if="carHasRegistrationWorkflow(item.data)"
                        class="inline-flex flex-col items-center mx-1 align-top"
                      >
                        <button
                          tabIndex="1"
                          class="px-1 py-1 text-white bg-teal-600 rounded text-xs font-bold"
                          title="تفاصيل التسجيل"
                          @click="openModalCarRegistrationDetails(item.data)"
                        >
                          تسجيل
                        </button>
                      </div>
                      <a  target="_blank"
                   
                      style="display: inline-flex;"
                      :href="`/api/getIndexAccountsSelas?user_id=${laravelData.client.id}&print=6&car_id=${item.data.id}`"
                      tabIndex="1"
                      class="px-1 py-1  text-white  m-1 bg-gray-900 rounded"
                      >
                      <print class="inline-flex" />
                      </a>
                      <!-- Badge المشتري إذا كانت السيارة مباعة في المبيعات الداخلية -->
                      <span
                        v-if="props.client?.has_internal_sales && item.data.internal_sale?.client"
                        class="px-2 py-1 m-1 bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200 rounded text-xs font-semibold"
                        style="min-width: 110px; display: block;"
                        title="مباعة في المبيعات الداخلية"
                      >
                        👤 {{ item.data.internal_sale.client.name }}
                      </span>
                      <!-- زر البيع إذا لم تكن مباعة -->
                      <Link
                        v-else-if="props.client?.has_internal_sales && !item.data.internal_sale"
                        :href="`/internalSales/${currentClientId}?car_id=${item.data.id}`"
                        tabIndex="1"
                        class="px-1 py-1  text-white  m-1 bg-purple-600 rounded hover:bg-purple-700 dark:bg-purple-700 dark:hover:bg-purple-800"
                        title="بيع في المبيعات الداخلية"
                      >
                        💰
                      </Link>
                    </td>
                    <td  className="border dark:border-gray-800 text-start px-2 py-1 print:hidden">
                      <a
                        v-for="(image, index) in item.data.car_images"
                        :key="index"
                        :href="getDownloadUrl(image.name)"
                        style="cursor: pointer;"
                        target="_blank"
                      >
                        <img :src="getImageUrl(image.name)" alt="" class="px-1" style="max-width: 80px;max-height: 50px;display: inline;" />
                      </a>
                    </td>

                    
                    <td
                      className="border dark:border-gray-800 text-start px-2 py-1 print:hidden"
                    >
                      <button
                        tabIndex="1"
                        style="min-width: 100px;"
                        class="px-1 py-1  text-white mx-1 bg-green-500 rounded"
                        v-if="distributedBalance != 0"
                        @click="openModalAddPayFromBalanceCar(item.data)"
                      >
                        دفع من الرصيد
                      </button>
                      <button
                        tabIndex="1"
                        style="min-width: 100px;"
                        v-if="((((calculateTotalFilteredAmount().totalAmount)*-1)-laravelData?.cars_discount)-(laravelData?.cars_sum)) != 0 && item.data.paid"
                        class="px-1 py-1 mt-1 text-white mx-1 bg-red-500 rounded"
                        @click="openModalDelPayFromBalanceCar(item.data)"
                      >
                       اعادة للرصيد
                      </button>
                      </td>
                      
                  </tr>
                  
                  <!-- صف الدفعة -->
                  <tr
                    v-if="item.type === 'payment'"
                    :class="[
                      'bg-gradient-to-r from-purple-50 to-pink-50 dark:from-purple-900/30 dark:to-pink-900/30 border-b dark:border-gray-700',
                      paymentReferencesCars(item) ? 'ring-2 ring-inset' : ''
                    ]"
                    :style="getPaymentHighlightStyle(item)"
                  >
                    <!-- 1. no -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 font-bold text-purple-800 dark:text-purple-200">
                      💳
                    </td>
                    <!-- 2-6. car_type to car_number -->
                    <td colspan="5" className="border dark:border-gray-800 text-start px-3 py-2">
                      <span class="font-semibold mr-2">{{ item.data.description }}</span>
                    </td>
                    <!-- 7-8. dinar, dolar_price -->
                    <td colspan="2" className="border dark:border-gray-800 text-center px-2 py-2"></td>
                    <!-- 9-12. print:hidden columns -->
                    <td colspan="4" className="border dark:border-gray-800 text-center px-2 py-2 print:hidden"></td>
                    <!-- 13-17. shipping to land_shipping -->
                    <td colspan="5" className="border dark:border-gray-800 text-center px-2 py-2"></td>
                    <!-- 18. total -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 font-bold text-red-700 dark:text-red-300 text-base bg-red-50 dark:bg-red-900/20">
                      <span class="text-red-600 dark:text-red-400">⬇️ -</span> {{ (item.data.amount * -1).toFixed(0) }}
                    </td>
                    <!-- 19. paid -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 bg-red-50 dark:bg-red-900/20"></td>
                    <!-- 20. discount -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 bg-red-50 dark:bg-red-900/20"></td>
                    <!-- 21. الرصيد -->
                    <td
                      className="border dark:border-gray-800 text-center px-2 py-2 font-bold text-base"
                      :class="{
                        'bg-purple-600 text-white dark:bg-purple-700': item.totalSum > 0,
                        'bg-green-600 text-white dark:bg-green-700': item.totalSum <= 0
                      }"
                    >
                      {{ item.totalSum?.toFixed(0) || 0 }}
                    </td>
                    <!-- 22. date -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 text-sm">
                        {{ item.data.created }}
                    </td>
                    <!-- 23. execute print:hidden -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 print:hidden">
                      <a  target="_blank"
                        style="display: inline-flex;"
                        :href="`/api/getIndexAccountsSelas?user_id=${laravelData.client.id}&print=2&transactions_id=${item.data.id}`"
                        tabIndex="1"
                        class="px-2 py-1 text-white bg-purple-600 rounded hover:bg-purple-700"
                      >
                        <print class="inline-flex" />
                      </a>
                    </td>
                    <!-- 24. تخزين print:hidden -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 print:hidden"></td>
                    <!-- 25. الرصيد print:hidden -->
                    <td className="border dark:border-gray-800 text-center px-2 py-2 print:hidden"></td>
                  </tr>
                  </template>
                  
                  <!-- صف الرصيد غير الموزع في آخر الجدول -->
                  <tr 
                    v-if="!showPaymentsInTable && distributedBalance != 0"
                    class="bg-gradient-to-r from-yellow-100 to-amber-100 dark:from-yellow-900/30 dark:to-amber-900/30 border-t-4 border-amber-500"
                  >
                    <!-- 1. no -->
                    <td className="border dark:border-gray-800 text-center px-2 py-3 font-bold">
                       
                    </td>
                    <!-- 2-17. باقي الأعمدة -->
                    <td colspan="16" className="border dark:border-gray-800 text-start px-4 py-3">
                      <span class="text-xl font-bold text-amber-800 dark:text-amber-200"> الرصيد غير الموزع على السيارات:</span>
                    </td>
                    <!-- 18. total -->
                    <td className="border dark:border-gray-800 text-center px-2 py-3"></td>
                    <!-- 19. paid -->
                    <td className="border dark:border-gray-800 text-center px-2 py-3"></td>
                    <!-- 20. discount -->
                    <td className="border dark:border-gray-800 text-center px-2 py-3"></td>
                    <!-- 21. الرصيد -->
                    <td className="border dark:border-gray-800 text-center px-2 py-3 font-bold text-xl bg-amber-200 dark:bg-amber-800 text-amber-900 dark:text-amber-100">
                      {{ distributedBalance.toFixed(0) }}
                    </td>
                    <!-- 22. date -->
                    <td className="border dark:border-gray-800 text-center px-2 py-3"></td>
                    <!-- 23-25. الأعمدة الأخرى -->
                    <td colspan="3" className="border dark:border-gray-800 text-center px-2 py-3 print:hidden"></td>
                  </tr>
                  
 
                </tbody>
              </table>
            </div>
          </div>

          <div class="mt-3 text-center" style="direction: ltr">
            <TailwindPagination
              :data="laravelData"
              @pagination-change-page="getResults"
              :limit="2"
            />
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<style>
.td {
  max-width: 200px; /* can be 100% ellipsis will happen when contents exceed it */
  text-overflow: ellipsis;
  overflow: hidden;
  white-space: nowrap;
}
.query-highlight-row {
  position: relative;
  scroll-margin-top: 160px;
}

.query-highlight-row.bg-green-200,
.query-highlight-row.dark\:bg-green-800 {
  background-color: rgba(250, 204, 21, 0.2) !important;
}

.query-highlight-row > td {
  background-image: linear-gradient(90deg, rgba(250, 204, 21, 0.22), rgba(250, 204, 21, 0.35));
  background-color: rgba(250, 204, 21, 0.25) !important;
  color: #1f2937;
}

.dark .query-highlight-row > td {
  background-image: linear-gradient(90deg, rgba(217, 119, 6, 0.35), rgba(217, 119, 6, 0.25));
  background-color: rgba(217, 119, 6, 0.25) !important;
  color: #f9fafb;
}

.query-highlight-row::after {
  content: "";
  position: absolute;
  inset: 0;
  border-radius: 0.375rem;
  box-shadow: 0 0 0 3px rgba(234, 179, 8, 0.45), 0 12px 30px -12px rgba(234, 179, 8, 0.6);
  pointer-events: none;
  animation: queryHighlightPulse 3s ease-in-out infinite;
}

@media (prefers-reduced-motion: reduce) {
  .query-highlight-row::after {
    animation: none;
  }
}

@keyframes queryHighlightPulse {
  0%, 100% {
    box-shadow: 0 0 0 2px rgba(234, 179, 8, 0.4), 0 10px 28px -14px rgba(234, 179, 8, 0.45);
  }
  50% {
    box-shadow: 0 0 0 4px rgba(234, 179, 8, 0.55), 0 14px 36px -10px rgba(234, 179, 8, 0.6);
  }
}

.query-highlight-row svg {
  color: #92400e;
}

.dark .query-highlight-row svg {
  color: #fbbf24;
}
</style>
