<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage } from '@inertiajs/inertia-vue3';
import { ref, onMounted, computed } from 'vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import WalletUserSearchSelect from '@/Components/WalletUserSearchSelect.vue';
import { useToast } from "vue-toastification";
import axios from 'axios';

const toast = useToast();
const page = usePage();
const isAdmin = computed(() => Number(page.props.value?.auth?.user?.type_id) === 1);

const activeTab = ref('system-config');
const loading = ref(false);
const saving = ref(false);

// System Config
const systemConfig = ref({
  first_title_ar: '',
  first_title_kr: '',
  second_title_ar: '',
  second_title_kr: '',
  third_title_ar: '',
  third_title_kr: '',
  default_price_s: [],
  default_price_p: [],
  usd_to_aed_rate: 3.6725,
  usd_to_dinar_rate: 150.00,
  direct_discount_base: 130000,
  contract_terms: [],
  contract_terms_2: [],
  external_contract_terms: [],
  external_contract_terms_2: [],
  contract_template: 1,
  contract_currency: 'usd',
  primary_color: '#c00',
  logo: null,
  logo_url: '/img/logo.png',
  login_background: null,
  login_background_url: null,
  wa_enabled: false,
  wa_tenant: '',
  wa_base_url: 'https://wa.intellij-app.com',
  wa_created_by: 'shipping-erp',
  wa_notify_client_debt: true,
  wa_notify_payment_receipt: true,
  wa_notify_car_added: true,
  wa_msg_client_debt: '',
  wa_msg_payment_receipt: '',
  wa_msg_car_added: '',
  car_expenses_wallet_user_id: '',
  najoom_client_id: null,
  najoom_api_url: '',
  najoom_api_token: '',
});

const carExpensesWalletSelected = ref(null);
const logoInput = ref(null);
const selectedLogoFile = ref(null);
const logoPreview = ref('');
const uploadingLogo = ref(false);

const bgInput = ref(null);
const selectedBgFile = ref(null);
const bgPreview = ref('');
const uploadingBg = ref(false);

// تحويل JSON arrays إلى arrays من objects {key, value}
const defaultPriceSItems = ref([]);
const defaultPricePItems = ref([]);
const contractTermsItems = ref([]);
const contractTerms2Items = ref([]);
const externalContractTermsItems = ref([]);
const externalContractTerms2Items = ref([]);

// Connected Systems
const systems = ref([]);
const showModal = ref(false);
const editingSystem = ref(null);
const formData = ref({
  name: '',
  domain: '',
  api_key: '',
  is_active: true
});

onMounted(() => {
  loadSystemConfig();
  loadSystems();
});

function onLogoSelected(event) {
  const file = event.target.files?.[0] || null;
  selectedLogoFile.value = file;
  if (logoPreview.value) {
    URL.revokeObjectURL(logoPreview.value);
    logoPreview.value = '';
  }
  if (file) {
    logoPreview.value = URL.createObjectURL(file);
  }
}

function onSettingsLogoError(event) {
  const src = String(event?.target?.src || '');
  if (src.includes('/media/system/') || src.includes('/uploads/system/') || src.includes('/img/system/') || src.includes('/storage/system/')) {
    return;
  }
  event.target.onerror = null;
  event.target.src = '/img/logo.jpg';
}

function uploadLogo() {
  if (!selectedLogoFile.value) return;
  const formDataLogo = new FormData();
  formDataLogo.append('logo', selectedLogoFile.value);
  uploadingLogo.value = true;
  axios.post('/api/system-config/logo', formDataLogo, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
    .then((response) => {
      systemConfig.value = response.data.config;
      if (response.data.logo_url) {
        systemConfig.value.logo_url = response.data.logo_url;
      }
      selectedLogoFile.value = null;
      if (logoPreview.value) {
        URL.revokeObjectURL(logoPreview.value);
        logoPreview.value = '';
      }
      if (logoInput.value) logoInput.value.value = '';
      toast.success('تم رفع الشعار بنجاح', {
        timeout: 2000,
        position: 'bottom-right',
        rtl: true,
      });
      // تحديث الشريط بعد ثبّت المسار في DB والملف على القرص
      setTimeout(() => window.location.reload(), 600);
    })
    .catch((error) => {
      console.error('Error uploading logo:', error);
      toast.error(error.response?.data?.error || 'فشل رفع الشعار', {
        timeout: 4000,
        position: 'bottom-right',
        rtl: true,
      });
    })
    .finally(() => {
      uploadingLogo.value = false;
    });
}

function removeLogo() {
  uploadingLogo.value = true;
  axios.delete('/api/system-config/logo')
    .then((response) => {
      if (response.data.config) {
        systemConfig.value = response.data.config;
      } else {
        systemConfig.value.logo = null;
        systemConfig.value.logo_url = response.data.logo_url || '/img/logo.png';
      }
      toast.success('تم حذف الشعار المخصص', {
        timeout: 2000,
        position: 'bottom-right',
        rtl: true,
      });
      setTimeout(() => window.location.reload(), 400);
    })
    .catch((error) => {
      console.error('Error deleting logo:', error);
      toast.error('فشل حذف الشعار', {
        timeout: 3000,
        position: 'bottom-right',
        rtl: true,
      });
    })
    .finally(() => {
      uploadingLogo.value = false;
    });
}

function onBgSelected(event) {
  const file = event.target.files?.[0] || null;
  selectedBgFile.value = file;
  if (bgPreview.value) {
    URL.revokeObjectURL(bgPreview.value);
    bgPreview.value = '';
  }
  if (file) {
    bgPreview.value = URL.createObjectURL(file);
  }
}

function uploadLoginBackground() {
  if (!selectedBgFile.value) return;
  const formDataBg = new FormData();
  formDataBg.append('login_background', selectedBgFile.value);
  uploadingBg.value = true;
  axios.post('/api/system-config/login-background', formDataBg, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
    .then((response) => {
      systemConfig.value = response.data.config;
      selectedBgFile.value = null;
      if (bgPreview.value) {
        URL.revokeObjectURL(bgPreview.value);
        bgPreview.value = '';
      }
      if (bgInput.value) bgInput.value.value = '';
      toast.success('تم رفع خلفية تسجيل الدخول', {
        timeout: 2000,
        position: 'bottom-right',
        rtl: true,
      });
    })
    .catch((error) => {
      console.error('Error uploading login background:', error);
      toast.error(error.response?.data?.error || 'فشل رفع الخلفية', {
        timeout: 3000,
        position: 'bottom-right',
        rtl: true,
      });
    })
    .finally(() => {
      uploadingBg.value = false;
    });
}

function removeLoginBackground() {
  uploadingBg.value = true;
  axios.delete('/api/system-config/login-background')
    .then((response) => {
      if (response.data.config) {
        systemConfig.value = response.data.config;
      } else {
        systemConfig.value.login_background = null;
        systemConfig.value.login_background_url = null;
      }
      toast.success('تم حذف خلفية تسجيل الدخول', {
        timeout: 2000,
        position: 'bottom-right',
        rtl: true,
      });
    })
    .catch((error) => {
      console.error('Error deleting login background:', error);
      toast.error('فشل حذف الخلفية', {
        timeout: 3000,
        position: 'bottom-right',
        rtl: true,
      });
    })
    .finally(() => {
      uploadingBg.value = false;
    });
}

function convertArrayToItems(data) {
  // إذا كان array، خذ العنصر الأول
  if (Array.isArray(data) && data.length > 0) {
    data = data[0];
  }
  
  // إذا لم يكن object، أرجع array فارغ
  if (!data || typeof data !== 'object' || Array.isArray(data)) {
    return [];
  }
  
  // تحويل object إلى array من {key, value}
  return Object.entries(data).map(([key, value], index) => ({
    id: Date.now() + index,
    key: key,
    value: value !== null && value !== undefined ? String(value) : ''
  }));
}

function convertItemsToArray(items) {
  // تحويل array من {key, value} إلى object واحد
  const result = {};
  items
    .filter(item => item.key && item.key.trim())
    .forEach(item => {
      // محاولة تحويل القيمة إلى رقم إذا أمكن
      const numValue = Number(item.value);
      result[item.key] = !isNaN(numValue) && item.value.trim() !== '' ? numValue : item.value;
    });
  return result;
}

function loadSystemConfig() {
  loading.value = true;
  axios.get('/api/system-config')
    .then(response => {
      systemConfig.value = {
        ...systemConfig.value,
        ...response.data,
        wa_enabled: !!response.data.wa_enabled,
        wa_tenant: response.data.wa_tenant || '',
        wa_base_url: response.data.wa_base_url || 'https://wa.intellij-app.com',
        wa_created_by: response.data.wa_created_by || 'shipping-erp',
        wa_notify_client_debt: response.data.wa_notify_client_debt !== false && response.data.wa_notify_client_debt !== 0,
        wa_notify_payment_receipt: response.data.wa_notify_payment_receipt !== false && response.data.wa_notify_payment_receipt !== 0,
        wa_notify_car_added: response.data.wa_notify_car_added !== false && response.data.wa_notify_car_added !== 0,
        wa_msg_client_debt: response.data.wa_msg_client_debt || '',
        wa_msg_payment_receipt: response.data.wa_msg_payment_receipt || '',
        wa_msg_car_added: response.data.wa_msg_car_added || '',
        car_expenses_wallet_user_id: response.data.car_expenses_wallet_user_id || null,
        najoom_client_id: response.data.najoom_client_id || null,
        najoom_api_url: response.data.najoom_api_url || '',
        najoom_api_token: response.data.najoom_api_token || '',
        direct_discount_base: Number(response.data.direct_discount_base) > 0
          ? Number(response.data.direct_discount_base)
          : 130000,
      };
      carExpensesWalletSelected.value = response.data.car_expenses_wallet || null;
      delete systemConfig.value.car_expenses_wallet;
      delete systemConfig.value.car_expenses_wallets;
      // تحويل JSON arrays إلى items للعرض
      const priceS = systemConfig.value.default_price_s || [];
      const priceP = systemConfig.value.default_price_p || [];
      const terms = systemConfig.value.contract_terms || [];
      const terms2 = systemConfig.value.contract_terms_2 || [];
      const externalTerms = systemConfig.value.external_contract_terms || [];
      const externalTerms2 = systemConfig.value.external_contract_terms_2 || [];
      
      defaultPriceSItems.value = convertArrayToItems(priceS);
      defaultPricePItems.value = convertArrayToItems(priceP);
      
      // تحميل شروط قالب 1
      if (Array.isArray(terms) && terms.length > 0) {
        contractTermsItems.value = terms.map((term, index) => ({ id: Date.now() + index, text: term }));
      } else {
        contractTermsItems.value = [
          { id: 1, text: 'علی البائع و المشتری تسجیل السیارة حسب قوانین مدیریة المرور العامة مع إجراء معاملة نقل الملکیة' },
          { id: 2, text: 'علی المشتری فحص السیارة قبل الشراء و نحن غیر مسؤولین بعد توقیع عقد المعرض' },
          { id: 3, text: 'الطرف الاول مسؤول عن کافة أنواع الغرامات قبل موعد الشراء' },
          { id: 4, text: 'صاحب المعرض غیر مسؤول عن السیارة بعد البیع و کل عقد غیر مختوم من المعرض یعتبر باطل' },
          { id: 5, text: 'علی المشتري تسجیل السیارة خلال شهر واحد' },
        ];
      }
      // تحميل شروط قالب 2
      if (Array.isArray(terms2) && terms2.length > 0) {
        contractTerms2Items.value = terms2.map((term, index) => ({ id: Date.now() + index + 1000, text: term }));
      } else {
        contractTerms2Items.value = [];
      }

      if (Array.isArray(externalTerms) && externalTerms.length > 0) {
        externalContractTermsItems.value = externalTerms.map((term, index) => ({ id: Date.now() + index + 2000, text: term }));
      } else {
        externalContractTermsItems.value = [];
      }
      if (Array.isArray(externalTerms2) && externalTerms2.length > 0) {
        externalContractTerms2Items.value = externalTerms2.map((term, index) => ({ id: Date.now() + index + 3000, text: term }));
      } else {
        externalContractTerms2Items.value = [];
      }
      
    })
    .catch(error => {
      console.error('Error loading system config:', error);
      toast.error('حدث خطأ أثناء تحميل إعدادات النظام', {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
    })
    .finally(() => {
      loading.value = false;
    });
}


function saveSystemConfig() {
  // تحويل items إلى arrays
  const priceS = convertItemsToArray(defaultPriceSItems.value);
  const priceP = convertItemsToArray(defaultPricePItems.value);
  
  const terms = contractTermsItems.value
    .filter(item => item.text && item.text.trim())
    .map(item => item.text.trim());
  const terms2 = contractTerms2Items.value
    .filter(item => item.text && item.text.trim())
    .map(item => item.text.trim());
  const externalTerms = externalContractTermsItems.value
    .filter(item => item.text && item.text.trim())
    .map(item => item.text.trim());
  const externalTerms2 = externalContractTerms2Items.value
    .filter(item => item.text && item.text.trim())
    .map(item => item.text.trim());
  
  const dataToSave = {
    ...systemConfig.value,
    contract_terms: terms,
    contract_terms_2: terms2,
    external_contract_terms: externalTerms,
    external_contract_terms_2: externalTerms2,
    contract_template: systemConfig.value.contract_template ?? 1,
    contract_currency: systemConfig.value.contract_currency ?? 'usd',
    primary_color: systemConfig.value.primary_color ?? '#c00',
    car_expenses_wallet_user_id: systemConfig.value.car_expenses_wallet_user_id
      ? Number(systemConfig.value.car_expenses_wallet_user_id)
      : null,
    najoom_client_id: systemConfig.value.najoom_client_id
      ? Number(systemConfig.value.najoom_client_id)
      : null,
    najoom_api_url: systemConfig.value.najoom_api_url || null,
    najoom_api_token: systemConfig.value.najoom_api_token || null,
    direct_discount_base: Number(systemConfig.value.direct_discount_base) > 0
      ? Number(systemConfig.value.direct_discount_base)
      : 130000,
  };
  delete dataToSave.car_expenses_wallets;
  delete dataToSave.car_expenses_wallet;
  delete dataToSave.logo_url;
  delete dataToSave.login_background_url;

  // الأسعار الافتراضية للمدير (type_id=1) فقط
  if (isAdmin.value) {
    dataToSave.default_price_s = priceS;
    dataToSave.default_price_p = priceP;
  } else {
    delete dataToSave.default_price_s;
    delete dataToSave.default_price_p;
  }
  
  saving.value = true;
  axios.put('/api/system-config', dataToSave)
    .then(response => {
      toast.success('تم حفظ إعدادات النظام بنجاح', {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
      systemConfig.value = response.data.config;
      carExpensesWalletSelected.value = response.data.config?.car_expenses_wallet || null;
      if (systemConfig.value.car_expenses_wallet) {
        delete systemConfig.value.car_expenses_wallet;
      }
      if (systemConfig.value.car_expenses_wallets) {
        delete systemConfig.value.car_expenses_wallets;
      }
      defaultPriceSItems.value = convertArrayToItems(systemConfig.value.default_price_s || []);
      defaultPricePItems.value = convertArrayToItems(systemConfig.value.default_price_p || []);
      
      const terms = systemConfig.value.contract_terms || [];
      const terms2 = systemConfig.value.contract_terms_2 || [];
      const externalTerms = systemConfig.value.external_contract_terms || [];
      const externalTerms2 = systemConfig.value.external_contract_terms_2 || [];
      if (Array.isArray(terms) && terms.length > 0) {
        contractTermsItems.value = terms.map((term, index) => ({ id: Date.now() + index, text: term }));
      }
      if (Array.isArray(terms2) && terms2.length > 0) {
        contractTerms2Items.value = terms2.map((term, index) => ({ id: Date.now() + index + 1000, text: term }));
      } else {
        contractTerms2Items.value = [];
      }
      if (Array.isArray(externalTerms) && externalTerms.length > 0) {
        externalContractTermsItems.value = externalTerms.map((term, index) => ({ id: Date.now() + index + 2000, text: term }));
      }
      if (Array.isArray(externalTerms2) && externalTerms2.length > 0) {
        externalContractTerms2Items.value = externalTerms2.map((term, index) => ({ id: Date.now() + index + 3000, text: term }));
      }
    })
    .catch(error => {
      console.error('Error saving system config:', error);
      toast.error('حدث خطأ أثناء حفظ إعدادات النظام', {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
    })
    .finally(() => {
      saving.value = false;
    });
}

function loadSystems() {
  axios.get('/api/all-connected-systems')
    .then(response => {
      systems.value = response.data;
    })
    .catch(error => {
      console.error('Error loading systems:', error);
      toast.error('حدث خطأ أثناء تحميل الأنظمة', {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
    });
}

function openAddModal() {
  editingSystem.value = null;
  formData.value = {
    name: '',
    domain: '',
    api_key: '',
    is_active: true
  };
  showModal.value = true;
}

function openEditModal(system) {
  editingSystem.value = system;
  formData.value = {
    name: system.name,
    domain: system.domain,
    api_key: system.api_key,
    is_active: system.is_active
  };
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  editingSystem.value = null;
  formData.value = {
    name: '',
    domain: '',
    api_key: '',
    is_active: true
  };
}

function saveSystem() {
  if (!formData.value.name || !formData.value.domain || !formData.value.api_key) {
    toast.error('يرجى ملء جميع الحقول المطلوبة', {
      timeout: 3000,
      position: "bottom-right",
      rtl: true,
    });
    return;
  }

  if (editingSystem.value) {
    axios.put(`/api/connected-systems/${editingSystem.value.id}`, formData.value)
      .then(response => {
        toast.success('تم تحديث النظام بنجاح', {
          timeout: 2000,
          position: "bottom-right",
          rtl: true,
        });
        loadSystems();
        closeModal();
      })
      .catch(error => {
        console.error('Error updating system:', error);
        toast.error('حدث خطأ أثناء تحديث النظام', {
          timeout: 3000,
          position: "bottom-right",
          rtl: true,
        });
      });
  } else {
    axios.post('/api/connected-systems', formData.value)
      .then(response => {
        toast.success('تم إضافة النظام بنجاح', {
          timeout: 2000,
          position: "bottom-right",
          rtl: true,
        });
        loadSystems();
        closeModal();
      })
      .catch(error => {
        console.error('Error adding system:', error);
        toast.error('حدث خطأ أثناء إضافة النظام', {
          timeout: 3000,
          position: "bottom-right",
          rtl: true,
        });
      });
  }
}

function deleteSystem(system) {
  if (!confirm(`هل أنت متأكد من حذف النظام "${system.name}"؟`)) {
    return;
  }

  axios.delete(`/api/connected-systems/${system.id}`)
    .then(response => {
      toast.success('تم حذف النظام بنجاح', {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
      loadSystems();
    })
    .catch(error => {
      console.error('Error deleting system:', error);
      toast.error('حدث خطأ أثناء حذف النظام', {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
    });
}

function toggleActive(system) {
  axios.put(`/api/connected-systems/${system.id}`, {
    is_active: !system.is_active
  })
    .then(response => {
      toast.success(`تم ${system.is_active ? 'تعطيل' : 'تفعيل'} النظام بنجاح`, {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
      loadSystems();
    })
    .catch(error => {
      console.error('Error toggling system:', error);
      toast.error('حدث خطأ أثناء تحديث حالة النظام', {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
    });
}

function addContractTerm() {
  contractTermsItems.value.push({
    id: Date.now(),
    text: ''
  });
}

function removeContractTerm(index) {
  contractTermsItems.value.splice(index, 1);
}
function addContractTerm2() {
  contractTerms2Items.value.push({ id: Date.now(), text: '' });
}
function removeContractTerm2(index) {
  contractTerms2Items.value.splice(index, 1);
}
function addExternalContractTerm() {
  externalContractTermsItems.value.push({ id: Date.now(), text: '' });
}
function removeExternalContractTerm(index) {
  externalContractTermsItems.value.splice(index, 1);
}
function addExternalContractTerm2() {
  externalContractTerms2Items.value.push({ id: Date.now(), text: '' });
}
function removeExternalContractTerm2(index) {
  externalContractTerms2Items.value.splice(index, 1);
}

const testingConnection = ref(false);
const showTagManagerModal = ref(false);
const managingTagsLoading = ref(false);
const carSearch = ref('');
const carsForTagMgmt = ref([]);
const carTagOptions = ref([]);
const tagSearch = ref('');
const selectedCarId = ref(null);
const selectedTagId = ref(null);
const newTagName = ref('');
const tagFromDate = ref('');
const tagToDate = ref('');

const selectedCarForTagMgmt = computed(() => {
  return carsForTagMgmt.value.find((car) => car.id === selectedCarId.value) || null;
});

const filteredCarTags = computed(() => {
  const q = (tagSearch.value || '').trim().toLowerCase();
  if (!q) return carTagOptions.value;
  return (carTagOptions.value || []).filter((t) => String(t?.name || '').toLowerCase().includes(q));
});

function testConnection() {
  if (!formData.value.domain || !formData.value.api_key) {
    toast.warning('الرجاء إدخال الدومين و API Key أولاً', {
      timeout: 2000,
      position: "bottom-right",
      rtl: true,
    });
    return;
  }

  testingConnection.value = true;
  
  axios.post('/api/test-connection', {
    domain: formData.value.domain,
    api_key: formData.value.api_key
  })
  .then(response => {
    if (response.data.success) {
      toast.success(response.data.message || 'تم التحقق من الاتصال بنجاح', {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
    } else {
      toast.error(response.data.message || 'فشل التحقق من الاتصال', {
        timeout: 3000,
        position: "bottom-right",
        rtl: true,
      });
    }
  })
  .catch(error => {
    const errorMessage = error.response?.data?.message || error.message || 'حدث خطأ أثناء التحقق من الاتصال';
    toast.error(errorMessage, {
      timeout: 3000,
      position: "bottom-right",
      rtl: true,
    });
  })
  .finally(() => {
    testingConnection.value = false;
  });
}

function openTagManagerModal() {
  showTagManagerModal.value = true;
  carSearch.value = '';
  tagSearch.value = '';
  selectedCarId.value = null;
  selectedTagId.value = null;
  newTagName.value = '';
  tagFromDate.value = '';
  tagToDate.value = '';
  loadCarTagOptions();
}

function closeTagManagerModal() {
  showTagManagerModal.value = false;
  selectedCarId.value = null;
  selectedTagId.value = null;
  tagSearch.value = '';
  newTagName.value = '';
}

function loadCarsForTagManagement() {
  managingTagsLoading.value = true;
  axios.get('/api/carsForTagManagement', {
    params: { q: carSearch.value || '', limit: 150 }
  })
    .then((response) => {
      carsForTagMgmt.value = response.data || [];
      if (selectedCarId.value) {
        const stillExists = carsForTagMgmt.value.some((car) => car.id === selectedCarId.value);
        if (!stillExists) {
          selectedCarId.value = null;
        }
      }
    })
    .catch((error) => {
      console.error(error);
      toast.error('حدث خطأ أثناء تحميل السيارات', {
        timeout: 2500,
        position: "bottom-right",
        rtl: true,
      });
    })
    .finally(() => {
      managingTagsLoading.value = false;
    });
}

function loadCarTagOptions() {
  axios.get('/api/carTags')
    .then((response) => {
      carTagOptions.value = response.data || [];
    })
    .catch((error) => {
      console.error(error);
    });
}

function addNewCarTag() {
  const name = (newTagName.value || '').trim();
  if (!name) {
    toast.warning('اكتب اسم التاغ أولاً', {
      timeout: 2000,
      position: "bottom-right",
      rtl: true,
    });
    return;
  }

  axios.post('/api/carTags', { name })
    .then(() => {
      newTagName.value = '';
      loadCarTagOptions();
      toast.success('تمت إضافة التاغ بنجاح', {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
    })
    .catch((error) => {
      console.error(error);
      toast.error('تعذر إضافة التاغ', {
        timeout: 2500,
        position: "bottom-right",
        rtl: true,
      });
    });
}

function deleteCarTagMaster(tag) {
  if (!tag?.id) return;
  if (!confirm(`هل تريد حذف التاغ "${tag.name}"؟`)) return;

  axios.post('/api/deleteCarTag', { id: tag.id })
    .then(() => {
      loadCarTagOptions();
      toast.success('تم حذف التاغ بنجاح', {
        timeout: 2000,
        position: "bottom-right",
        rtl: true,
      });
    })
    .catch((error) => {
      console.error(error);
      toast.error('تعذر حذف التاغ', {
        timeout: 2500,
        position: "bottom-right",
        rtl: true,
      });
    });
}

function printCarTagDetails(tag) {
  if (!tag?.id) return;
  const query = new URLSearchParams({ tag_id: String(tag.id) });
  if (tagFromDate.value && tagToDate.value) {
    query.set('from', tagFromDate.value);
    query.set('to', tagToDate.value);
  }
  window.open(`/printCarTagDetails?${query.toString()}`, '_blank');
}

// ─── Driving Authorization Text ──────────────────────────────────────────────
const drivingText = ref('');
const drivingDefault = ref('');
const drivingPlaceholders = ref({});
const drivingLoaded = ref(false);
const drivingSaving = ref(false);

async function loadDrivingText() {
  if (drivingLoaded.value) return;

  try {
    const { data } = await axios.get('/api/driving-authorizations/template');
    drivingText.value = data.text || '';
    drivingDefault.value = data.default || '';
    drivingPlaceholders.value = data.placeholders || {};
    drivingLoaded.value = true;
  } catch (error) {
    toast.error('تعذر جلب نص تخويل القيادة');
  }
}

async function saveDrivingText() {
  drivingSaving.value = true;
  try {
    const { data } = await axios.post('/api/driving-authorizations/template', {
      driving_authorization_text: drivingText.value,
    });
    drivingText.value = data.text || '';
    toast.success(data.message || 'تم الحفظ');
  } catch (error) {
    toast.error(error?.response?.data?.message || 'تعذر حفظ النص');
  } finally {
    drivingSaving.value = false;
  }
}

// ─── Database Insights ───────────────────────────────────────────────────────
const dbData    = ref(null);
const dbLoading = ref(false);
const vacuuming = ref(false);
const configContents = ref(null);
const configContentsLoading = ref(false);
const dbColors  = ['#6366f1','#22c55e','#f59e0b','#3b82f6','#ec4899','#14b8a6','#fb923c','#a855f7','#ef4444','#64748b'];

const dbTables = computed(() => dbData.value?.tables ?? []);
const dbTableQuery = ref('');
const dbFilteredTables = computed(() => {
  const q = dbTableQuery.value.trim().toLowerCase();
  if (!q) {
    return dbTables.value;
  }

  return dbTables.value.filter((row) => String(row.name ?? '').toLowerCase().includes(q));
});
const dbChartTables = computed(() => {
  const tables = dbTables.value;
  if (tables.length <= 10) {
    return tables;
  }

  const top = tables.slice(0, 10);
  const rest = tables.slice(10);
  const restSize = rest.reduce((sum, row) => sum + (row.size_bytes ?? 0), 0);
  const restRows = rest.reduce((sum, row) => sum + (row.rows ?? 0), 0);
  const total = dbData.value?.db_size ?? restSize;

  return [
    ...top,
    {
      name: 'أخرى',
      rows: restRows,
      size_bytes: restSize,
      percent: total > 0 ? Math.round((restSize / total) * 10000) / 100 : null,
    },
  ];
});

const dbChartGradient = computed(() => {
  const tables = dbChartTables.value;
  if (!tables.length) return '#334155';
  const total = dbData.value?.db_size ?? tables.reduce((s, r) => s + (r.size_bytes ?? 0), 0);
  let offset = 0;
  const stops = [];
  tables.forEach((row, idx) => {
    const pct = total > 0 ? ((row.size_bytes ?? 0) / total) * 100 : 0;
    const color = dbColors[idx % dbColors.length];
    stops.push(`${color} ${offset.toFixed(2)}%`);
    offset += pct;
    stops.push(`${color} ${offset.toFixed(2)}%`);
  });
  if (offset < 100) { stops.push(`#334155 ${offset.toFixed(2)}%`, '#334155 100%'); }
  return `conic-gradient(${stops.join(', ')})`;
});

function formatDbBytes(bytes) {
  if (bytes == null) return '—';
  if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
  if (bytes >= 1048576)    return (bytes / 1048576).toFixed(1) + ' MB';
  if (bytes >= 1024)       return (bytes / 1024).toFixed(0) + ' KB';
  return bytes + ' B';
}

async function loadDbInsights() {
  if (dbLoading.value) return;
  dbLoading.value = true;
  try {
    const { data } = await axios.get('/system/database-insights');
    dbData.value = data;
  } catch (e) {
    toast.error('تعذّر تحميل معلومات قاعدة البيانات');
  } finally {
    dbLoading.value = false;
  }
}

async function loadConfigContents() {
  if (configContentsLoading.value) return;
  configContentsLoading.value = true;
  try {
    const { data } = await axios.get('/api/system-config/contents');
    configContents.value = data;
  } catch (error) {
    toast.error(error?.response?.data?.error || 'تعذر تحميل محتوى جدول الإعدادات');
  } finally {
    configContentsLoading.value = false;
  }
}

function formatConfigValue(value) {
  if (value === null || value === undefined) return '—';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

async function runVacuum() {
  vacuuming.value = true;
  try {
    const { data } = await axios.post('/system/database-vacuum');
    toast.success(data.message + (data.saved ? ` | وُفِّر: ${formatDbBytes(data.saved)}` : ''));
    await loadDbInsights();
  } catch (e) {
    toast.error('فشل VACUUM');
  } finally {
    vacuuming.value = false;
  }
}
</script>

<template>
  <Head title="إعدادات النظام" />
  <AuthenticatedLayout>
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
        إعدادات النظام
      </h2>
    </template>

    <div class="py-12">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
          <div class="p-6 text-gray-900 dark:text-gray-100">
            <!-- Tabs -->
            <div class="border-b border-gray-200 dark:border-gray-700 mb-6">
              <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button
                  @click="activeTab = 'system-config'"
                  :class="activeTab === 'system-config' 
                    ? 'border-blue-500 text-blue-600 dark:text-blue-400' 
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                  class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm"
                >
                  إعدادات النظام
                </button>
                <button
                  @click="activeTab = 'connected-systems'"
                  :class="activeTab === 'connected-systems' 
                    ? 'border-blue-500 text-blue-600 dark:text-blue-400' 
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                  class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm"
                >
                  الأنظمة المتصلة
                </button>
                <button
                  @click="activeTab = 'whatsapp'"
                  :class="activeTab === 'whatsapp' 
                    ? 'border-blue-500 text-blue-600 dark:text-blue-400' 
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                  class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm"
                >
                  إشعارات واتساب
                </button>
                <button
                  @click="activeTab = 'driving'; loadDrivingText()"
                  :class="activeTab === 'driving'
                    ? 'border-blue-500 text-blue-600 dark:text-blue-400'
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                  class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm"
                >
                  نص تخويل القيادة
                </button>
                <button
                  @click="activeTab = 'database'; loadDbInsights()"
                  :class="activeTab === 'database' 
                    ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' 
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                  class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm"
                >
                  🗄️ قاعدة البيانات
                </button>
                <button
                  v-if="isAdmin"
                  @click="activeTab = 'config-contents'; loadConfigContents()"
                  :class="activeTab === 'config-contents'
                    ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400'
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                  class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm"
                >
                  محتوى جدول الإعدادات
                </button>
              </nav>
            </div>

            <!-- System Config Tab -->
            <div v-show="activeTab === 'system-config'" class="space-y-6">
              <div class="mb-4 flex justify-between items-center">
                <h3 class="text-lg font-semibold mb-4">إعدادات العناوين</h3>
                <button
                  @click="openTagManagerModal"
                  type="button"
                  class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700"
                >
                  إدارة تاغات السيارات
                </button>
              </div>

              <div v-if="loading" class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-gray-900 dark:border-white"></div>
              </div>

              <div v-else class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <InputLabel for="first_title_ar" value="اسم الشركة / العنوان الأول (عربي)" />
                    <TextInput
                      id="first_title_ar"
                      v-model="systemConfig.first_title_ar"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="مثال: شركة كمال كمال جلال"
                    />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                      يظهر في صفحة تسجيل الدخول والإيصالات كاسم الشركة.
                    </p>
                  </div>
                  <div>
                    <InputLabel for="first_title_kr" value="العنوان الأول (كردي)" />
                    <TextInput
                      id="first_title_kr"
                      v-model="systemConfig.first_title_kr"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="العنوان الأول بالكردية"
                    />
                  </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <InputLabel for="second_title_ar" value="العنوان الثاني (عربي)" />
                    <TextInput
                      id="second_title_ar"
                      v-model="systemConfig.second_title_ar"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="العنوان الثاني بالعربية"
                    />
                  </div>
                  <div>
                    <InputLabel for="second_title_kr" value="العنوان الثاني (كردي)" />
                    <TextInput
                      id="second_title_kr"
                      v-model="systemConfig.second_title_kr"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="العنوان الثاني بالكردية"
                    />
                  </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <InputLabel for="third_title_ar" value="العنوان الثالث (عربي)" />
                    <TextInput
                      id="third_title_ar"
                      v-model="systemConfig.third_title_ar"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="العنوان الثالث بالعربية"
                    />
                  </div>
                  <div>
                    <InputLabel for="third_title_kr" value="العنوان الثالث (كردي)" />
                    <TextInput
                      id="third_title_kr"
                      v-model="systemConfig.third_title_kr"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="العنوان الثالث بالكردية"
                    />
                  </div>
                </div>

                <!-- سعر الصرف -->
                <div class="mt-6 border-t pt-6">
                  <h4 class="text-md font-semibold mb-4">إعدادات العملات</h4>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <InputLabel for="usd_to_aed_rate" value="سعر صرف الدولار مقابل الدرهم الإماراتي (USD → AED)" />
                      <div class="flex items-center gap-2">
                        <span class="text-2xl">💵</span>
                        <TextInput
                          id="usd_to_aed_rate"
                          v-model="systemConfig.usd_to_aed_rate"
                          type="number"
                          step="0.0001"
                          min="0"
                          class="mt-1 block w-full"
                          placeholder="3.6725"
                        />
                        <span class="text-sm text-gray-600 dark:text-gray-400 whitespace-nowrap">درهم</span>
                      </div>
                      <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        مثال: 1 دولار = {{ systemConfig.usd_to_aed_rate }} درهم إماراتي
                      </p>
                    </div>

                    <div>
                      <InputLabel for="usd_to_dinar_rate" value="سعر 100 دولار بالدينار (USD → IQD)" />
                      <div class="flex items-center gap-2">
                        <span class="text-2xl">💰</span>
                        <TextInput
                          id="usd_to_dinar_rate"
                          v-model="systemConfig.usd_to_dinar_rate"
                          type="number"
                          step="0.01"
                          min="0"
                          class="mt-1 block w-full"
                          placeholder="150.00"
                        />
                        <span class="text-sm text-gray-600 dark:text-gray-400 whitespace-nowrap">دينار</span>
                      </div>
                      <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        مثال: 100 دولار = {{ systemConfig.usd_to_dinar_rate }} دينار عراقي
                      </p>
                    </div>
                  </div>

                  <div class="mt-4 max-w-xl">
                    <InputLabel for="direct_discount_base" value="مبلغ أساس الخصم المباشر والمنفست" />
                    <TextInput
                      id="direct_discount_base"
                      v-model="systemConfig.direct_discount_base"
                      type="number"
                      step="1"
                      min="1"
                      class="mt-1 block w-full"
                      placeholder="130000"
                      :disabled="!isAdmin"
                    />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                      يُستخدم في صفحة الزبون لحساب عمودَي «جمرك منفست» و«خصم مباشر».
                      ينطبق على السيارات الجديدة فقط — السيارات القديمة تبقى على القيمة المحفوظة عند إدخالها (130000 إن لم تُحفظ قيمة أخرى).
                      يمكن للمدير فقط تعديل هذا المبلغ.
                    </p>
                  </div>
                </div>

                <!-- قالب العقد -->
                <div class="mt-6 border-t pt-6">
                  <InputLabel for="contract_template" value="قالب العقد" class="mb-2" />
                  <select
                    id="contract_template"
                    v-model.number="systemConfig.contract_template"
                    class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                  >
                    <option :value="1">قالب 1 (الافتراضي)</option>
                    <option :value="2">قالب 2</option>
                    <option :value="3">قالب 3 (محدّث)</option>
                  </select>
                  <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    يحدد شكل عقد البيع عند الطباعة.
                  </p>
                </div>

                <!-- اللون الأساسي للعقود -->
                <div class="mt-6 border-t pt-6">
                  <h4 class="text-md font-semibold mb-4">إعدادات مظهر العقد</h4>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <InputLabel for="primary_color" value="اللون الأساسي للعقود" class="mb-2" />
                      <div class="flex items-center gap-2">
                        <input
                          id="primary_color"
                          v-model="systemConfig.primary_color"
                          type="color"
                          class="h-10 w-16 rounded border border-gray-300 dark:border-gray-600 cursor-pointer"
                        />
                        <TextInput
                          v-model="systemConfig.primary_color"
                          type="text"
                          class="mt-1 block flex-1"
                          placeholder="#c00"
                        />
                      </div>
                      <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        اللون المستخدم في حدود وعناوين العقود (مثل #c00 للأحمر)
                      </p>
                    </div>
                    <div>
                      <InputLabel value="شعار النظام" class="mb-2" />
                      <div class="flex items-start gap-4">
                        <img
                          :src="logoPreview || systemConfig.logo_url || '/img/logo.png'"
                          alt="Logo"
                          class="h-16 w-auto max-w-[160px] object-contain rounded border border-gray-200 dark:border-gray-700 bg-white p-1"
                          @error="onSettingsLogoError"
                        />
                        <div class="flex flex-col gap-2">
                          <input
                            ref="logoInput"
                            type="file"
                            accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                            class="block w-full text-sm text-gray-600 dark:text-gray-300 file:mr-2 file:py-1.5 file:px-3 file:rounded file:border-0 file:bg-indigo-600 file:text-white hover:file:bg-indigo-700"
                            @change="onLogoSelected"
                          />
                          <div class="flex gap-2">
                            <button
                              type="button"
                              class="px-3 py-1.5 text-sm rounded bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50"
                              :disabled="!selectedLogoFile || uploadingLogo"
                              @click="uploadLogo"
                            >
                              {{ uploadingLogo ? 'جاري الرفع...' : 'رفع الشعار' }}
                            </button>
                            <button
                              v-if="systemConfig.logo"
                              type="button"
                              class="px-3 py-1.5 text-sm rounded bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-100 hover:bg-gray-300 disabled:opacity-50"
                              :disabled="uploadingLogo"
                              @click="removeLogo"
                            >
                              حذف المخصص
                            </button>
                          </div>
                          <p class="text-xs text-gray-500 dark:text-gray-400">
                            PNG / JPG / WEBP حتى 2MB — يظهر في الواجهة والإيصالات وصفحة الدخول.
                          </p>
                        </div>
                      </div>
                    </div>
                  </div>

                  <div class="mt-6">
                    <InputLabel value="خلفية صفحة تسجيل الدخول" class="mb-2" />
                    <div class="flex flex-col md:flex-row items-start gap-4">
                      <div
                        class="w-full md:w-64 h-36 rounded border border-gray-200 dark:border-gray-700 overflow-hidden bg-slate-900 relative"
                      >
                        <img
                          v-if="bgPreview || systemConfig.login_background_url"
                          :src="bgPreview || systemConfig.login_background_url"
                          alt="Login background"
                          class="absolute inset-0 w-full h-full object-cover"
                        />
                        <div
                          v-else
                          class="absolute inset-0 flex items-center justify-center text-xs text-gray-400 px-3 text-center"
                        >
                          بدون صورة — تُستخدم الخلفية الافتراضية
                        </div>
                      </div>
                      <div class="flex flex-col gap-2 flex-1">
                        <input
                          ref="bgInput"
                          type="file"
                          accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                          class="block w-full text-sm text-gray-600 dark:text-gray-300 file:mr-2 file:py-1.5 file:px-3 file:rounded file:border-0 file:bg-rose-600 file:text-white hover:file:bg-rose-700"
                          @change="onBgSelected"
                        />
                        <div class="flex gap-2 flex-wrap">
                          <button
                            type="button"
                            class="px-3 py-1.5 text-sm rounded bg-rose-600 text-white hover:bg-rose-700 disabled:opacity-50"
                            :disabled="!selectedBgFile || uploadingBg"
                            @click="uploadLoginBackground"
                          >
                            {{ uploadingBg ? 'جاري الرفع...' : 'رفع الخلفية' }}
                          </button>
                          <button
                            v-if="systemConfig.login_background"
                            type="button"
                            class="px-3 py-1.5 text-sm rounded bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-100 hover:bg-gray-300 disabled:opacity-50"
                            :disabled="uploadingBg"
                            @click="removeLoginBackground"
                          >
                            حذف الخلفية
                          </button>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                          صورة أفقية مفضّلة (1920×1080) — PNG / JPG / WEBP حتى 5MB. تظهر كخلفية كاملة في صفحة تسجيل الدخول.
                        </p>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- عملة العقد -->
                <div class="mt-4">
                  <InputLabel for="contract_currency" value="عملة عرض السعر والدفع في العقد" class="mb-2" />
                  <select
                    id="contract_currency"
                    v-model="systemConfig.contract_currency"
                    class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                  >
                    <option value="usd">دولار أمريكي ($)</option>
                    <option value="dinar">دينار عراقي (د.ع)</option>
                  </select>
                  <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    عند اختيار الدينار، يُستخدم سعر 100 دولار بالدينار من الإعدادات للتحويل.
                  </p>
                </div>

                <!-- شروط قالب 1 -->
                <div class="mt-6 border-t pt-6">
                  <div class="flex justify-between items-center mb-4">
                    <h4 class="text-md font-semibold">شروط قالب 1</h4>
                    <button
                      @click="addContractTerm"
                      type="button"
                      class="px-4 py-2 bg-green-600 text-white text-sm rounded hover:bg-green-700"
                    >
                      إضافة شرط جديد
                    </button>
                  </div>
                  <div class="space-y-3">
                    <div
                      v-for="(term, index) in contractTermsItems"
                      :key="term.id || index"
                      class="flex gap-2 items-start"
                    >
                      <div class="flex-1">
                        <textarea
                          v-model="term.text"
                          rows="2"
                          class="w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm px-3 py-2"
                          :placeholder="`الشرط ${index + 1}`"
                        ></textarea>
                      </div>
                      <button
                        @click="removeContractTerm(index)"
                        type="button"
                        class="px-3 py-2 bg-red-600 text-white text-sm rounded hover:bg-red-700 mt-1"
                      >
                        حذف
                      </button>
                    </div>
                    <p v-if="contractTermsItems.length === 0" class="text-sm text-gray-500 text-center py-4">
                      لا توجد شروط. اضغط "إضافة شرط جديد" لإضافة شرط.
                    </p>
                  </div>
                  <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    💡 شروط قالب العقد الأول. الشرط الأخير (التاريخ والوقت) يُضاف تلقائياً.
                  </p>
                </div>

                <!-- شروط قالب 2 -->
                <div class="mt-6 border-t pt-6">
                  <div class="flex justify-between items-center mb-4">
                    <h4 class="text-md font-semibold">شروط قالب 2</h4>
                    <button
                      @click="addContractTerm2"
                      type="button"
                      class="px-4 py-2 bg-green-600 text-white text-sm rounded hover:bg-green-700"
                    >
                      إضافة شرط جديد
                    </button>
                  </div>
                  <div class="space-y-3">
                    <div
                      v-for="(term, index) in contractTerms2Items"
                      :key="term.id || index"
                      class="flex gap-2 items-start"
                    >
                      <div class="flex-1">
                        <textarea
                          v-model="term.text"
                          rows="2"
                          class="w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm px-3 py-2"
                          :placeholder="`الشرط ${index + 1}`"
                        ></textarea>
                      </div>
                      <button
                        @click="removeContractTerm2(index)"
                        type="button"
                        class="px-3 py-2 bg-red-600 text-white text-sm rounded hover:bg-red-700 mt-1"
                      >
                        حذف
                      </button>
                    </div>
                    <p v-if="contractTerms2Items.length === 0" class="text-sm text-gray-500 text-center py-4">
                      لا توجد شروط لقالب 2. اضغط "إضافة شرط جديد" لإضافة شرط.
                    </p>
                  </div>
                  <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    💡 شروط قالب العقد الثاني. إذا كانت فارغة، يُستخدم قالب 1 كبديل.
                  </p>
                </div>

                <div class="mt-6 border-t pt-6">
                  <div class="flex justify-between items-center mb-4">
                    <h4 class="text-md font-semibold text-violet-700 dark:text-violet-300">شروط العقد الخارجي — قالب 1</h4>
                    <button @click="addExternalContractTerm" type="button" class="px-4 py-2 bg-violet-600 text-white text-sm rounded hover:bg-violet-700">إضافة شرط</button>
                  </div>
                  <div class="space-y-3">
                    <div v-for="(term, index) in externalContractTermsItems" :key="term.id || index" class="flex gap-2 items-start">
                      <textarea v-model="term.text" rows="2" class="flex-1 w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md px-3 py-2" :placeholder="`شرط خارجي ${index + 1}`"></textarea>
                      <button @click="removeExternalContractTerm(index)" type="button" class="px-3 py-2 bg-red-600 text-white text-sm rounded">حذف</button>
                    </div>
                  </div>
                </div>

                <div class="mt-6 border-t pt-6">
                  <div class="flex justify-between items-center mb-4">
                    <h4 class="text-md font-semibold text-violet-700 dark:text-violet-300">شروط العقد الخارجي — قالب 2</h4>
                    <button @click="addExternalContractTerm2" type="button" class="px-4 py-2 bg-violet-600 text-white text-sm rounded hover:bg-violet-700">إضافة شرط</button>
                  </div>
                  <div class="space-y-3">
                    <div v-for="(term, index) in externalContractTerms2Items" :key="term.id || index" class="flex gap-2 items-start">
                      <textarea v-model="term.text" rows="2" class="flex-1 w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md px-3 py-2" :placeholder="`شرط خارجي 2 - ${index + 1}`"></textarea>
                      <button @click="removeExternalContractTerm2(index)" type="button" class="px-3 py-2 bg-red-600 text-white text-sm rounded">حذف</button>
                    </div>
                  </div>
                </div>

                <div v-if="isAdmin" class="mt-6 border-t pt-6">
                  <h4 class="text-md font-semibold mb-4">الأسعار الافتراضية</h4>
                  
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- الأسعار الافتراضية للمبيعات -->
                    <div>
                      <InputLabel for="default_price_s" value="الأسعار الافتراضية للمبيعات" class="mb-2" />
                      <div class="space-y-2 max-h-96 overflow-y-auto border border-gray-200 dark:border-gray-600 rounded p-2">
                        <div
                          v-for="(item, index) in defaultPriceSItems"
                          :key="item.id || index"
                          class="flex gap-2 items-center p-2 bg-gray-50 dark:bg-gray-700 rounded"
                        >
                          <input
                            v-model="item.key"
                            type="text"
                            placeholder="المفتاح"
                            readonly
                            class="flex-1 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm px-3 py-2 bg-gray-100"
                          />
                          <input
                            v-model="item.value"
                            type="text"
                            placeholder="القيمة"
                            class="flex-1 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm px-3 py-2"
                          />
                        </div>
                        <p v-if="defaultPriceSItems.length === 0" class="text-sm text-gray-500 text-center py-4">
                          لا توجد عناصر
                        </p>
                      </div>
                    </div>

                    <!-- الأسعار الافتراضية للمشتريات -->
                    <div>
                      <InputLabel for="default_price_p" value="الأسعار الافتراضية للمشتريات" class="mb-2" />
                      <div class="space-y-2 max-h-96 overflow-y-auto border border-gray-200 dark:border-gray-600 rounded p-2">
                        <div
                          v-for="(item, index) in defaultPricePItems"
                          :key="item.id || index"
                          class="flex gap-2 items-center p-2 bg-gray-50 dark:bg-gray-700 rounded"
                        >
                          <input
                            v-model="item.key"
                            type="text"
                            placeholder="المفتاح"
                            readonly
                            class="flex-1 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm px-3 py-2 bg-gray-100"
                          />
                          <input
                            v-model="item.value"
                            type="text"
                            placeholder="القيمة"
                            class="flex-1 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm px-3 py-2"
                          />
                        </div>
                        <p v-if="defaultPricePItems.length === 0" class="text-sm text-gray-500 text-center py-4">
                          لا توجد عناصر
                        </p>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="border-t border-gray-200 dark:border-gray-700 pt-6">
                  <h3 class="text-base font-semibold mb-2 text-gray-900 dark:text-gray-100">
                    ربط حساب نجوم
                  </h3>
                  <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                    تحديد صفحة الحساب التي يظهر عليها زر "تشيك نجوم" للمقارنة مع shipinghalf
                  </p>
                  <div class="max-w-lg">
                    <InputLabel for="najoom_client_id" value="ID حساب نجوم" />
                    <TextInput
                      id="najoom_client_id"
                      v-model="systemConfig.najoom_client_id"
                      type="number"
                      class="mt-1 block w-full"
                      placeholder="أدخل ID الحساب من رابط صفحته"
                    />
                    <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                      مثال: إذا رابط الصفحة هو /showClients/42 فأدخل 42
                    </p>
                  </div>

                  <div class="max-w-lg mt-4">
                    <InputLabel for="najoom_api_url" value="رابط API موقع نجوم" />
                    <TextInput
                      id="najoom_api_url"
                      v-model="systemConfig.najoom_api_url"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="https://shipinghalf.test/api/vehicles"
                      dir="ltr"
                    />
                  </div>

                  <div class="max-w-lg mt-4">
                    <InputLabel for="najoom_api_token" value="توكن API موقع نجوم" />
                    <TextInput
                      id="najoom_api_token"
                      v-model="systemConfig.najoom_api_token"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="Bearer token"
                      dir="ltr"
                    />
                  </div>
                </div>

                <div class="border-t border-gray-200 dark:border-gray-700 pt-6">
                  <h3 class="text-base font-semibold mb-2 text-gray-900 dark:text-gray-100">
                    ترحيل مصاريف التسجيل
                  </h3>
                  <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                    القاصة الافتراضية التي يُرحَّل إليها توتال دفعات السيارة عند الإكمال
                  </p>
                  <div class="max-w-lg">
                    <InputLabel for="car_expenses_wallet_user_id" value="قاسة الترحيل الافتراضية" />
                    <WalletUserSearchSelect
                      v-model="systemConfig.car_expenses_wallet_user_id"
                      v-model:selected-user="carExpensesWalletSelected"
                    />
                    <p
                      v-if="carExpensesWalletSelected?.name"
                      class="mt-2 text-xs text-green-700 dark:text-green-400"
                    >
                      المحدد حالياً: {{ carExpensesWalletSelected.name }}
                      — {{ carExpensesWalletSelected.type_label || '—' }}
                    </p>
                  </div>
                </div>

                <div class="flex justify-end mt-6">
                  <button
                    @click="saveSystemConfig"
                    :disabled="saving"
                    class="px-6 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed"
                  >
                    {{ saving ? 'جاري الحفظ...' : 'حفظ الإعدادات' }}
                  </button>
                </div>
              </div>
            </div>

            <!-- WhatsApp Notifications Tab -->
            <div v-show="activeTab === 'whatsapp'" class="space-y-6">
              <div class="mb-2">
                <h3 class="text-lg font-semibold">ربط طابور واتساب (WA Queue)</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                  إرسال الإشعارات عبر
                  <span class="font-mono text-xs">https://wa.intellij-app.com/{tenant}/api/v1/queue</span>
                </p>
              </div>

              <div v-if="loading" class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-gray-900 dark:border-white"></div>
              </div>

              <div v-else class="space-y-6">
                <div class="flex items-center gap-3 p-4 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                  <input
                    id="wa_enabled"
                    v-model="systemConfig.wa_enabled"
                    type="checkbox"
                    class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                  />
                  <InputLabel for="wa_enabled" value="تفعيل إرسال واتساب عبر الطابور" class="!mb-0" />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <InputLabel for="wa_tenant" value="Tenant ID" />
                    <TextInput
                      id="wa_tenant"
                      v-model="systemConfig.wa_tenant"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="مثال: kaml-kamal"
                    />
                    <p class="mt-1 text-xs text-gray-500">معرف الزبون في نظام الاراسل — لا تشارك الرابط علناً</p>
                  </div>
                  <div>
                    <InputLabel for="wa_base_url" value="Base URL" />
                    <TextInput
                      id="wa_base_url"
                      v-model="systemConfig.wa_base_url"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="https://wa.intellij-app.com"
                    />
                  </div>
                  <div>
                    <InputLabel for="wa_created_by" value="Created By" />
                    <TextInput
                      id="wa_created_by"
                      v-model="systemConfig.wa_created_by"
                      type="text"
                      class="mt-1 block w-full"
                      placeholder="shipping-erp"
                    />
                  </div>
                </div>

                <div>
                  <h4 class="font-medium mb-3">الأحداث المفعّلة</h4>
                  <div class="space-y-3">
                    <label class="flex items-center gap-3">
                      <input v-model="systemConfig.wa_notify_client_debt" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm" />
                      <span>إخطار الزبائن (تذكير الدين من الداشبورد)</span>
                    </label>
                    <label class="flex items-center gap-3">
                      <input v-model="systemConfig.wa_notify_payment_receipt" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm" />
                      <span>وصل الدفع (قبض مباشر للزبون)</span>
                    </label>
                    <label class="flex items-center gap-3">
                      <input v-model="systemConfig.wa_notify_car_added" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm" />
                      <span>إضافة سيارة</span>
                    </label>
                  </div>
                </div>

                <div class="space-y-4">
                  <h4 class="font-medium">قوالب الرسائل (اختياري)</h4>
                  <p class="text-xs text-gray-500">
                    متغيرات متاحة: <code>{name}</code> <code>{amount}</code> <code>{vin}</code> <code>{count}</code> <code>{company}</code>
                  </p>
                  <div>
                    <InputLabel for="wa_msg_client_debt" value="رسالة إخطار الزبائن" />
                    <textarea
                      id="wa_msg_client_debt"
                      v-model="systemConfig.wa_msg_client_debt"
                      rows="4"
                      class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                      placeholder="اتركه فارغاً لاستخدام الرسالة الافتراضية"
                    />
                  </div>
                  <div>
                    <InputLabel for="wa_msg_payment_receipt" value="رسالة وصل الدفع" />
                    <textarea
                      id="wa_msg_payment_receipt"
                      v-model="systemConfig.wa_msg_payment_receipt"
                      rows="3"
                      class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                      placeholder="السلام عليكم {name}، تم استلام دفعة بمبلغ {amount}. — {company}"
                    />
                  </div>
                  <div>
                    <InputLabel for="wa_msg_car_added" value="رسالة إضافة سيارة" />
                    <textarea
                      id="wa_msg_car_added"
                      v-model="systemConfig.wa_msg_car_added"
                      rows="3"
                      class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                      placeholder="السلام عليكم {name}، تم إضافة {count} سيارة برقم الشاصي: {vin}. — {company}"
                    />
                  </div>
                </div>

                <div class="flex justify-end mt-6">
                  <button
                    @click="saveSystemConfig"
                    :disabled="saving"
                    class="px-6 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed"
                  >
                    {{ saving ? 'جاري الحفظ...' : 'حفظ إعدادات واتساب' }}
                  </button>
                </div>
              </div>
            </div>

            <!-- Driving Authorization Text Tab -->
            <div v-show="activeTab === 'driving'" class="space-y-6" dir="rtl">
              <div>
                <h3 class="text-lg font-semibold">نص تخويل القيادة الثابت</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                  هذا النص يظهر تلقائياً عند إنشاء كتاب تخويل قيادة من قائمة سيارات الزبون، ويمكن تعديله قبل الطباعة.
                </p>
              </div>

              <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                <p class="text-sm font-semibold mb-2">المتغيرات المتاحة</p>
                <div class="flex flex-wrap gap-2">
                  <button
                    v-for="(label, key) in drivingPlaceholders"
                    :key="key"
                    type="button"
                    class="px-2 py-1 text-xs rounded bg-gray-100 dark:bg-gray-700 dark:text-gray-200 hover:bg-gray-200"
                    @click="drivingText += ' ' + key"
                  >
                    {{ key }} — {{ label }}
                  </button>
                </div>
              </div>

              <div>
                <InputLabel for="driving_authorization_text" value="النص" />
                <textarea
                  id="driving_authorization_text"
                  v-model="drivingText"
                  rows="8"
                  dir="rtl"
                  :disabled="!isAdmin"
                  class="mt-1 block w-full border-gray-300 rounded-md shadow-sm dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600 disabled:opacity-60"
                ></textarea>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                  اترك الحقل فارغاً للرجوع إلى النص الافتراضي.
                </p>
              </div>

              <div class="flex justify-end gap-3">
                <button
                  type="button"
                  class="px-4 py-2 rounded bg-gray-500 text-white hover:bg-gray-600"
                  @click="drivingText = drivingDefault"
                >
                  استعادة النص الافتراضي
                </button>
                <button
                  type="button"
                  :disabled="drivingSaving || !isAdmin"
                  class="px-6 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50"
                  @click="saveDrivingText"
                >
                  {{ drivingSaving ? 'جاري الحفظ...' : 'حفظ النص' }}
                </button>
              </div>
            </div>

            <!-- Connected Systems Tab -->
            <div v-show="activeTab === 'connected-systems'" class="space-y-6">
              <div class="mb-4 flex justify-between items-center">
                <h3 class="text-lg font-semibold">قائمة الأنظمة المتصلة</h3>
                <button
                  @click="openAddModal"
                  class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"
                >
                  إضافة نظام جديد
                </button>
              </div>

              <div class="overflow-x-auto">
                <table class="w-full text-sm text-right text-gray-500 dark:text-gray-400">
                  <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                    <tr>
                      <th class="px-4 py-3">الاسم</th>
                      <th class="px-4 py-3">الدومين</th>
                      <th class="px-4 py-3">API Key</th>
                      <th class="px-4 py-3">الحالة</th>
                      <th class="px-4 py-3">تنفيذ</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="system in systems"
                      :key="system.id"
                      class="bg-white border-b dark:bg-gray-800 dark:border-gray-700"
                    >
                      <td class="px-4 py-3">{{ system.name }}</td>
                      <td class="px-4 py-3">{{ system.domain }}</td>
                      <td class="px-4 py-3">
                        <code class="text-xs bg-gray-100 dark:bg-gray-700 px-2 py-1 rounded">
                          {{ system.api_key.substring(0, 10) }}...
                        </code>
                      </td>
                      <td class="px-4 py-3">
                        <span
                          :class="system.is_active ? 'bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100' : 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'"
                          class="px-2 py-1 text-xs font-semibold rounded"
                        >
                          {{ system.is_active ? 'مفعل' : 'معطل' }}
                        </span>
                      </td>
                      <td class="px-4 py-3">
                        <div class="flex gap-2">
                          <button
                            @click="toggleActive(system)"
                            :class="system.is_active ? 'bg-yellow-500 hover:bg-yellow-600' : 'bg-green-500 hover:bg-green-600'"
                            class="px-3 py-1 text-white text-sm rounded"
                          >
                            {{ system.is_active ? 'تعطيل' : 'تفعيل' }}
                          </button>
                          <button
                            @click="openEditModal(system)"
                            class="px-3 py-1 bg-blue-500 text-white text-sm rounded hover:bg-blue-600"
                          >
                            تعديل
                          </button>
                          <button
                            @click="deleteSystem(system)"
                            class="px-3 py-1 bg-red-500 text-white text-sm rounded hover:bg-red-600"
                          >
                            حذف
                          </button>
                        </div>
                      </td>
                    </tr>
                    <tr v-if="systems.length === 0">
                      <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                        لا توجد أنظمة متصلة
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Car Tag Manager Modal -->
    <div
      v-if="showTagManagerModal"
      class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50"
      @click.self="closeTagManagerModal"
    >
      <div class="relative top-10 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-md bg-white dark:bg-gray-800">
        <div class="mt-1">
          <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white">
              إدارة تاغات السيارات (قائمة التاغات)
            </h3>
            <button
              @click="closeTagManagerModal"
              type="button"
              class="px-3 py-1 bg-gray-500 text-white rounded hover:bg-gray-600"
            >
              إغلاق
            </button>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
            <div>
              <InputLabel value="إضافة تاغ جديد" />
              <div class="flex gap-2">
                <TextInput
                  v-model="newTagName"
                  type="text"
                  class="mt-1 block w-full"
                  placeholder="مثال: تركيا"
                />
                <button
                  @click="addNewCarTag"
                  type="button"
                  class="mt-1 px-3 py-2 bg-green-600 text-white rounded hover:bg-green-700"
                >
                  إضافة
                </button>
              </div>
            </div>

            <div>
              <InputLabel for="tag_search" value="فلتر التاغ" />
              <TextInput
                v-model="tagSearch"
                type="text"
                class="mt-1 block w-full"
                placeholder="اكتب اسم التاغ للبحث"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
            <div>
              <InputLabel value="من تاريخ (للطباعة)" />
              <TextInput
                v-model="tagFromDate"
                type="date"
                class="mt-1 block w-full"
              />
            </div>
            <div>
              <InputLabel value="إلى تاريخ (للطباعة)" />
              <TextInput
                v-model="tagToDate"
                type="date"
                class="mt-1 block w-full"
              />
            </div>
          </div>

          <div class="flex items-center justify-between mb-3">
            <div class="text-sm text-gray-600 dark:text-gray-300">
              عدد التاغات: <strong>{{ (carTagOptions || []).length }}</strong>
            </div>
            <div class="text-sm text-gray-600 dark:text-gray-300">
              المعروض: <strong>{{ (filteredCarTags || []).length }}</strong>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-sm text-right text-gray-500 dark:text-gray-400">
              <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                <tr>
                  <th class="px-4 py-3">التاغ</th>
                  <th class="px-4 py-3">عدد السيارات</th>
                  <th class="px-4 py-3">إجراءات</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="tag in filteredCarTags"
                  :key="tag.id"
                  class="bg-white border-b dark:bg-gray-800 dark:border-gray-700"
                >
                  <td class="px-4 py-3 whitespace-nowrap">{{ tag.name }}</td>
                  <td class="px-4 py-3 whitespace-nowrap">{{ tag.cars_count ?? 0 }}</td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <div class="flex gap-2 justify-end">
                      <button
                        type="button"
                        class="px-3 py-1 bg-indigo-600 text-white text-sm rounded hover:bg-indigo-700"
                        @click="printCarTagDetails(tag)"
                      >
                        طباعة
                      </button>
                      <button
                        type="button"
                        class="px-3 py-1 bg-red-600 text-white text-sm rounded hover:bg-red-700"
                        @click="deleteCarTagMaster(tag)"
                      >
                        حذف
                      </button>
                    </div>
                  </td>
                </tr>
                <tr v-if="(filteredCarTags || []).length === 0">
                  <td colspan="3" class="px-4 py-6 text-center text-gray-500">
                    لا توجد تاغات
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Database Tab -->
    <div v-show="activeTab === 'database'" class="space-y-6 px-4 sm:px-6 lg:px-8 py-6">
      <!-- Vacuum hint -->
      <div v-if="dbData && dbData.free_bytes > 10 * 1024 * 1024"
        class="flex flex-wrap items-center gap-3 p-4 rounded-xl border border-amber-400 bg-amber-50 dark:bg-amber-900/20">
        <span class="text-amber-700 dark:text-amber-300 font-medium flex-1">
          ⚠️ {{ formatDbBytes(dbData.free_bytes) }} مساحة حرة قابلة للاسترجاع — شغّل VACUUM لتصغير ملف قاعدة البيانات
        </span>
        <button :disabled="vacuuming"
          @click="runVacuum"
          class="px-4 py-2 bg-amber-500 text-white rounded-lg font-bold hover:bg-amber-600 disabled:opacity-60 flex items-center gap-2">
          <span v-if="vacuuming" class="animate-spin inline-block w-4 h-4 border-2 border-white border-t-transparent rounded-full"></span>
          {{ vacuuming ? 'جارٍ التنفيذ…' : '🗜️ تشغيل VACUUM' }}
        </button>
      </div>

      <!-- Loading -->
      <div v-if="dbLoading" class="flex items-center gap-3 text-gray-500 py-8 justify-center">
        <span class="animate-spin inline-block w-6 h-6 border-2 border-indigo-500 border-t-transparent rounded-full"></span>
        جارٍ تحليل قاعدة البيانات…
      </div>

      <template v-else-if="dbData">
        <!-- Summary stats -->
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
          <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4">
            <p class="text-xs text-gray-500 mb-1">الحجم الإجمالي</p>
            <p class="text-xl font-bold">{{ formatDbBytes(dbData.db_size) }}</p>
          </div>
          <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4">
            <p class="text-xs text-gray-500 mb-1">مستخدم</p>
            <p class="text-xl font-bold">{{ formatDbBytes(dbData.used_bytes) }}</p>
          </div>
          <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4">
            <p class="text-xs text-gray-500 mb-1">مساحة حرة</p>
            <p class="text-xl font-bold text-green-600">{{ formatDbBytes(dbData.free_bytes) }}</p>
          </div>
        </div>

        <!-- Chart + table list -->
        <div class="flex flex-col lg:flex-row gap-6">
          <!-- Donut -->
          <div class="flex-shrink-0 flex justify-center">
            <div class="relative w-40 h-40">
              <div class="w-40 h-40 rounded-full" :style="{ background: dbChartGradient }"></div>
              <div class="absolute inset-0 flex items-center justify-center">
                <div class="w-20 h-20 rounded-full bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 flex items-center justify-center">
                  <span class="text-xs text-gray-500 text-center">{{ dbTables.length }}<br>جدول</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Table list -->
          <div class="flex-1 overflow-x-auto">
            <div class="flex flex-wrap items-center gap-2 mb-2">
              <input
                v-model="dbTableQuery"
                type="search"
                class="block w-full max-w-xs rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 text-sm"
                placeholder="بحث عن جدول…"
              />
              <span class="text-xs text-gray-500">{{ dbFilteredTables.length }} / {{ dbTables.length }}</span>
            </div>
            <div class="max-h-[28rem] overflow-auto">
            <table class="w-full text-sm text-right">
              <thead class="text-xs text-gray-500 border-b dark:border-gray-700 sticky top-0 bg-white dark:bg-gray-800">
                <tr>
                  <th class="py-2 font-medium">الجدول</th>
                  <th class="py-2 font-medium text-center">الصفوف</th>
                  <th class="py-2 font-medium text-center">الحجم</th>
                  <th class="py-2 font-medium text-center">%</th>
                  <th class="py-2"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in dbFilteredTables" :key="row.name" class="border-b dark:border-gray-700/50 hover:bg-gray-50 dark:hover:bg-gray-700/30">
                  <td class="py-2 flex items-center gap-2">
                    <span class="inline-block w-3 h-3 rounded-full flex-shrink-0" :style="{ background: dbColors[idx % dbColors.length] }"></span>
                    <code class="text-xs">{{ row.name }}</code>
                  </td>
                  <td class="py-2 text-center text-gray-500">{{ (row.rows ?? 0).toLocaleString() }}</td>
                  <td class="py-2 text-center font-semibold">{{ formatDbBytes(row.size_bytes) }}</td>
                  <td class="py-2 text-center text-gray-500">{{ row.percent != null ? row.percent.toFixed(1) + '%' : '—' }}</td>
                  <td class="py-2">
                    <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5">
                      <div class="h-1.5 rounded-full" :style="{ width: Math.max(row.percent ?? 0, 1) + '%', background: dbColors[idx % dbColors.length] }"></div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
            </div>
          </div>
        </div>
      </template>

      <div v-else-if="!dbLoading" class="text-center text-gray-400 py-8">
        <button @click="loadDbInsights" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">
          تحميل المعلومات
        </button>
      </div>
    </div>

    <div v-show="activeTab === 'config-contents' && isAdmin" class="space-y-4 px-4 sm:px-6 lg:px-8 py-6" dir="rtl">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="text-lg font-semibold">محتوى جدول system_config</h3>
          <p class="text-sm text-gray-500 dark:text-gray-400">عرض قراءة فقط للقيم المحفوظة في قاعدة البيانات.</p>
        </div>
        <button @click="loadConfigContents" :disabled="configContentsLoading" class="rounded bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700 disabled:opacity-50">
          {{ configContentsLoading ? 'جاري التحميل...' : 'تحديث' }}
        </button>
      </div>

      <div v-if="configContentsLoading" class="py-8 text-center text-gray-500">جاري تحميل محتوى الإعدادات...</div>
      <div v-else-if="configContents" class="overflow-auto rounded-lg border border-gray-200 dark:border-gray-700">
        <table class="min-w-full text-sm text-right">
          <thead class="sticky top-0 bg-gray-100 dark:bg-gray-700">
            <tr>
              <th v-for="column in configContents.columns" :key="column" class="whitespace-nowrap px-3 py-2 font-semibold">{{ column }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, rowIndex) in configContents.rows" :key="row.id ?? rowIndex" class="border-t border-gray-200 dark:border-gray-700 align-top">
              <td v-for="column in configContents.columns" :key="column" class="max-w-sm whitespace-pre-wrap break-all px-3 py-2 font-mono text-xs">{{ formatConfigValue(row[column]) }}</td>
            </tr>
            <tr v-if="configContents.rows.length === 0"><td :colspan="configContents.columns.length || 1" class="px-3 py-6 text-center text-gray-500">لا توجد إعدادات محفوظة.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modal -->
    <div
      v-if="showModal"
      class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50"
      @click.self="closeModal"
    >
      <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white dark:bg-gray-800">
        <div class="mt-3">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            {{ editingSystem ? 'تعديل النظام' : 'إضافة نظام جديد' }}
          </h3>
          
          <div class="mb-4">
            <InputLabel for="name" value="اسم النظام" />
            <TextInput
              id="name"
              v-model="formData.name"
              type="text"
              class="mt-1 block w-full"
              placeholder="مثال: نظام أربيل"
            />
          </div>

          <div class="mb-4">
            <InputLabel for="domain" value="الدومين" />
            <TextInput
              id="domain"
              v-model="formData.domain"
              type="text"
              class="mt-1 block w-full"
              placeholder="https://system2.example.com"
            />
          </div>

          <div class="mb-4">
            <InputLabel for="api_key" value="API Key" />
            <div class="flex gap-2">
              <TextInput
                id="api_key"
                v-model="formData.api_key"
                type="text"
                class="mt-1 block flex-1"
                placeholder="alaa"
              />
              <button
                @click="testConnection"
                :disabled="testingConnection || !formData.domain || !formData.api_key"
                class="mt-1 px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700 disabled:bg-gray-400 disabled:cursor-not-allowed flex items-center gap-2"
                type="button"
              >
                <span v-if="testingConnection" class="inline-block animate-spin rounded-full h-4 w-4 border-b-2 border-white"></span>
                <span>{{ testingConnection ? 'جارٍ التحقق...' : 'التحقق من الاتصال' }}</span>
              </button>
            </div>
          </div>

          <div class="mb-4">
            <label class="flex items-center">
              <input
                v-model="formData.is_active"
                type="checkbox"
                class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"
              />
              <span class="mr-2 text-sm text-gray-600 dark:text-gray-400">نشط</span>
            </label>
          </div>

          <div class="flex justify-end gap-2">
            <button
              @click="closeModal"
              class="px-4 py-2 bg-gray-500 text-white rounded hover:bg-gray-600"
            >
              إلغاء
            </button>
            <button
              @click="saveSystem"
              class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"
            >
              حفظ
            </button>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
