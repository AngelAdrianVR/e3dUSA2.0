<template>
  <div class="relative">
    <el-tooltip content="Notificaciones Generales" placement="bottom">
      <button @click.stop="toggleDropdown"
        class="relative flex justify-center items-center size-14 p-3 rounded-lg transition-colors duration-300 hover:bg-gray-100 dark:hover:bg-slate-700">
        <img src="/images/notification3d.png" alt="" class="w-[80%]">
        <span v-if="!isOpen && badgeUnreadCount > 0" class="absolute top-2 right-1 flex h-5 min-w-5 items-center justify-center"
            :title="`${badgeUnreadCount} notificaciones nuevas`">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
            <span class="relative inline-flex items-center justify-center rounded-full h-5 min-w-5 px-1 bg-red-500 text-white text-[10px] font-bold">
                {{ badgeUnreadCount > 99 ? '99+' : badgeUnreadCount }}
            </span>
        </span>
      </button>
    </el-tooltip>

    <transition enter-active-class="transition ease-out duration-200" enter-from-class="transform opacity-0 scale-95"
      enter-to-class="transform opacity-100 scale-100" leave-active-class="transition ease-in duration-75"
      leave-from-class="transform opacity-100 scale-100" leave-to-class="transform opacity-0 scale-95">
      <div v-if="isOpen" v-click-outside="closeDropdown"
        class="absolute right-0 mt-2 w-80 sm:w-[30rem] bg-white dark:bg-slate-800 rounded-xl shadow-2xl overflow-hidden z-50 border dark:border-slate-700 flex flex-col">
        
        <div class="flex items-start justify-between gap-3 p-4 border-b dark:border-slate-700 bg-gray-50 dark:bg-slate-800/50">
          <div class="min-w-0">
            <h3 class="font-bold text-gray-800 dark:text-gray-200">Notificaciones</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              {{ unreadNotificationsCount }} pendiente{{ unreadNotificationsCount === 1 ? '' : 's' }}
            </p>
          </div>
          <div class="flex flex-col items-end gap-1 shrink-0">
            <button v-if="unreadNotificationsCount > 0" @click.stop="markAllAsRead"
              class="text-xs font-semibold text-primary hover:underline">
              Marcar todas como vistas
            </button>
            <button @click.stop="openAllNotifications"
              class="text-xs font-semibold text-primary hover:underline">
              Ver todas <i class="fa-solid fa-arrow-up-right-from-square ml-1 text-[10px]"></i>
            </button>
          </div>
        </div>

        <div class="flex flex-wrap gap-1.5 px-3 py-2 border-b border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800">
          <button @click.stop="setCategory('')"
            class="inline-flex items-center gap-1 rounded-full border border-blue-300 px-2.5 py-1 text-[11px] font-semibold transition-colors dark:border-blue-700"
            :class="activeCategory === ''
              ? 'bg-primary text-white'
              : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-slate-700 dark:text-gray-300 dark:hover:bg-slate-600'">
            Todas
            <span class="rounded-full bg-black/10 px-1.5 py-0.5 text-[10px]">{{ unreadNotificationsCount }}</span>
          </button>
          <button v-for="category in categoryList" :key="category.key" @click.stop="setCategory(category.key)"
            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[11px] font-semibold transition-colors"
            :class="categoryFilterClass(category.key)">
            {{ category.label }}
            <span class="rounded-full bg-black/10 px-1.5 py-0.5 text-[10px]">{{ categoryUnread(category.key) }}</span>
          </button>
        </div>

        <div class="max-h-[30rem] overflow-y-auto flex-grow">
          <div v-if="loading" class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">
            <i class="fa-solid fa-spinner fa-spin mr-2"></i> Cargando notificaciones...
          </div>

          <template v-if="groupedCategories.length">
            <div v-for="category in groupedCategories" :key="category.key">
              <!-- Encabezado de categoría con su conteo de pendientes -->
              <div v-if="activeCategory" class="sticky top-0 z-10 flex items-center justify-between gap-3 px-4 py-2 bg-gray-100/95 dark:bg-slate-700/95 backdrop-blur border-b border-gray-200 dark:border-slate-600">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-300">
                  {{ category.label }}
                </span>
                <span class="text-[11px] font-semibold rounded-full px-2 py-0.5"
                  :class="categoryUnread(category.key) > 0
                    ? 'bg-red-100 text-red-600 dark:bg-red-900/40 dark:text-red-300'
                    : 'bg-gray-200 text-gray-500 dark:bg-slate-700 dark:text-gray-400'">
                  {{ categoryUnread(category.key) }} pendiente{{ categoryUnread(category.key) === 1 ? '' : 's' }}
                </span>
              </div>

              <ul v-if="category.notifications.length">
                <li v-for="notification in category.notifications" :key="notification.id"
                  :class="['group relative flex items-start gap-3 border-b border-slate-200 p-4 dark:border-b-slate-700 transition-colors duration-200 hover:bg-gray-50 dark:hover:bg-slate-700/50',
                           { 'bg-blue-50/50 dark:bg-slate-900/50': isUnread(notification) }]">

                  <!-- Selector para acciones masivas -->
                  <div class="flex-shrink-0 pt-1">
                    <input type="checkbox" v-model="selectedNotifications" :value="notification.id"
                      @click.stop
                      title="Seleccionar"
                      class="rounded border-gray-300 dark:border-slate-600 text-blue-600 shadow-sm focus:ring-blue-500 dark:bg-slate-700 dark:checked:bg-blue-500">
                  </div>

                  <!-- Contenido principal de la notificación -->
                  <div @click="handleNotificationClick(notification)" class="flex items-start gap-3.5 flex-grow cursor-pointer min-w-0">
                    <!-- Avatar estilo Facebook con insignia 3D -->
                    <div class="relative flex-shrink-0">
                      <img v-if="notification.actor && notification.actor.avatar_url" :src="notification.actor.avatar_url" :alt="notification.actor.name"
                        class="size-14 rounded-full object-cover ring-2 shadow-lg shadow-slate-400/40 dark:shadow-black/50 transition-transform duration-200 group-hover:scale-105"
                        :class="categoryTheme(notification.category).ring">
                      <div v-else
                        class="size-14 rounded-full flex items-center justify-center text-white text-base font-bold ring-2 ring-white dark:ring-slate-900 shadow-lg shadow-slate-400/40 dark:shadow-black/50 bg-gradient-to-br transition-transform duration-200 group-hover:scale-105"
                        :class="categoryTheme(notification.category).avatar">
                        {{ avatarInitials(notification) }}
                      </div>
                      <span class="absolute -bottom-1 -right-1 flex size-7 items-center justify-center rounded-full text-white text-xs ring-2 ring-white dark:ring-slate-900 shadow-md bg-gradient-to-br"
                        :class="toneTheme(notification.tone)">
                        <i :class="notification.data.icon || categoryIcon(notification.category)"></i>
                      </span>
                    </div>

                    <div class="flex-grow min-w-0 pt-0.5">
                      <div class="flex items-center gap-2 min-w-0">
                        <p class="truncate text-[13px] font-semibold text-gray-900 dark:text-gray-100">
                          {{ notification.data.title || notification.category_label || category.label }}
                        </p>
                        <span v-if="isUnread(notification)"
                          class="shrink-0 rounded-full bg-blue-500 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-white shadow-sm">
                          Nueva
                        </span>
                      </div>
                      <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300 leading-snug" v-html="notification.data.message"></p>
                      <p class="mt-1 flex flex-wrap items-center gap-x-1 text-[11px] text-gray-400 dark:text-gray-500">
                        <i class="fa-regular fa-clock text-[9px]"></i>
                        <span>{{ formatTimeAgo(notification.created_at) }}</span>
                        <span v-if="notification.actor" class="truncate">· {{ notification.actor.name }}</span>
                      </p>
                    </div>
                  </div>

                  <!-- Acciones: marcar como vista y eliminar -->
                  <div class="flex items-center gap-1 shrink-0">
                    <el-tooltip v-if="isUnread(notification)" content="Marcar como vista" placement="top">
                      <button @click.stop="markNotificationRead(notification)"
                              class="flex items-center justify-center w-7 h-7 rounded-full bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-300 transition-colors hover:bg-emerald-500 hover:text-white">
                        <i class="fa-solid fa-check text-xs"></i>
                      </button>
                    </el-tooltip>
                    <button @click.stop="deleteNotification(notification.id)"
                            class="flex items-center justify-center w-7 h-7 rounded-full bg-gray-200 dark:bg-slate-600 text-gray-500 dark:text-gray-300 opacity-0 group-hover:opacity-100 transition-opacity duration-300 hover:bg-red-500 hover:text-white dark:hover:bg-red-500">
                      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                      </svg>
                    </button>
                  </div>
                </li>
              </ul>

              <p v-else class="px-4 py-3 text-xs text-gray-400 dark:text-gray-500">
                Sin notificaciones recientes en esta categoría.
              </p>
            </div>
          </template>
          
          <div v-else class="p-8 text-center">
            <svg class="mx-auto h-12 w-12 text-gray-300 dark:text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15.586 15.586a2 2 0 112.828 2.828M11.05 11.05a2 2 0 00-2.828 2.828m.014-11.014a2 2 0 012.828 0M1.636 6.036a2 2 0 010-2.828m12.728 0a2 2 0 012.828 0M1.636 17.964a2 2 0 010 2.828m12.728 0a2 2 0 012.828 0M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-800 dark:text-gray-300">
              {{ activeCategory ? 'Sin notificaciones' : 'Todo al día' }}
            </h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
              {{ activeCategory ? 'No hay notificaciones en esta categoría.' : 'No tienes notificaciones nuevas.' }}
            </p>
            <button v-if="activeCategory" @click.stop="setCategory('')"
              class="mt-3 text-xs font-semibold text-primary hover:underline">
              Ver todas las categorías
            </button>
          </div>
        </div>

        <!-- Footer para acciones masivas -->
        <div v-if="selectedNotifications.length > 0" class="p-2 border-t dark:border-slate-700 bg-gray-50 dark:bg-slate-800/50 flex items-center gap-2">
            <button v-if="hasUnreadSelected" @click="markSelectedAsRead"
                    class="flex-1 text-center px-3 py-2 text-sm font-medium text-white rounded-md bg-emerald-600 hover:bg-emerald-700 transition-colors duration-200">
                Marcar como vistas ({{ unreadSelectedCount }})
            </button>
            <button @click="deleteSelected"
                    class="flex-1 text-center px-3 py-2 text-sm font-medium text-white rounded-md bg-red-600 hover:bg-red-700 transition-colors duration-200">
                Eliminar ({{ selectedNotifications.length }})
            </button>
        </div>
      </div>
    </transition>
  </div>
</template>

<script>
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { ElMessage } from 'element-plus';
import { formatDistanceToNow } from 'date-fns';
import { es } from 'date-fns/locale';

const DEFAULT_CATEGORIES = [
  { key: 'ventas', label: 'Ventas', unread: 0 },
  { key: 'produccion', label: 'Producción', unread: 0 },
  { key: 'diseno', label: 'Diseño', unread: 0 },
  { key: 'requisiciones', label: 'Requisiciones', unread: 0 },
  { key: 'otros', label: 'Otros', unread: 0 },
];

const vClickOutside = {
  beforeMount(el, binding) {
    el.clickOutsideEvent = function(event) {
      if (!(el === event.target || el.contains(event.target))) {
        binding.value(event);
      }
    };
    document.body.addEventListener('click', el.clickOutsideEvent);
  },
  unmounted(el) {
    document.body.removeEventListener('click', el.clickOutsideEvent);
  },
};

export default {
  directives: { clickOutside: vClickOutside },
  props: {
    notifications: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
  },
  data() {
    return { 
      isOpen: false,
      selectedNotifications: [], // IDs seleccionadas para acciones masivas
      readLocally: [], // Se actualiza de inmediato al marcar como vista
      items: null, // Últimas 30 notificaciones obtenidas del servidor
      activeCategory: '',
      serverCategories: [],
      loading: false,
      lastSeenUnreadCount: null, // Pendientes ya vistos al abrir la campana
    };
  },
  mounted() {
    this.restoreBadgeState();
    window.addEventListener('notifications-badge-seen', this.handleBadgeSeen);
  },
  beforeUnmount() {
    window.removeEventListener('notifications-badge-seen', this.handleBadgeSeen);
  },
  computed: {
    categoryList() {
      if (this.serverCategories?.length) return this.serverCategories;
      if (this.categories?.length) return this.categories;
      return DEFAULT_CATEGORIES;
    },
    displayNotifications() {
      return this.items ?? this.notifications;
    },
    groupedCategories() {
      if (!this.activeCategory) {
        return this.displayNotifications.length
          ? [{ key: 'todas', label: 'Todas', notifications: this.displayNotifications }]
          : [];
      }

      const grouped = {};
      const source = this.activeCategory
        ? this.displayNotifications.filter((notification) => (notification.category || 'otros') === this.activeCategory)
        : this.displayNotifications;

      source.forEach((notification) => {
        const key = notification.category || 'otros';
        grouped[key] = [...(grouped[key] ?? []), notification];
      });

      const categories = this.activeCategory
        ? this.categoryList.filter((category) => category.key === this.activeCategory)
        : this.categoryList;

      return categories
        .map((category) => ({ ...category, notifications: grouped[category.key] ?? [] }))
        .filter((category) => category.notifications.length > 0
          || (!this.activeCategory && this.categoryUnread(category.key) > 0));
    },
    unreadNotificationsCount() {
      return this.categoryList.reduce((total, category) => total + this.categoryUnread(category.key), 0);
    },
    badgeStorageKey() {
      const userId = this.$page?.props?.auth?.user?.id ?? 'anon';

      return `notifications-bell-seen:${userId}`;
    },
    badgeUnreadCount() {
      const total = this.unreadNotificationsCount;

      if (total <= 0) return 0;
      if (this.lastSeenUnreadCount === null) return total;

      return Math.max(total - this.lastSeenUnreadCount, 0);
    },
    hasUnreadSelected() {
      return this.unreadSelectedCount > 0;
    },
    unreadSelectedCount() {
      return this.selectedNotifications.filter((id) => {
        const notification = this.displayNotifications.find((item) => item.id === id);

        return notification && this.isUnread(notification);
      }).length;
    },
  },
  methods: {
    isUnread(notification) {
      return !notification.read_at && !this.readLocally.includes(notification.id);
    },
    categoryUnread(key) {
      const category = this.categoryList.find((item) => item.key === key);
      const markedNow = this.displayNotifications.filter(
        (notification) => (notification.category || 'otros') === key
          && !notification.read_at
          && this.readLocally.includes(notification.id)
      ).length;

      return Math.max((category?.unread ?? 0) - markedNow, 0);
    },
    toggleDropdown() { 
      this.isOpen = !this.isOpen;

      if (this.isOpen) {
        this.loadNotifications().then(() => this.markBadgeAsSeen(true));
      }
    },
    closeDropdown() { 
      this.isOpen = false; 
    },
    restoreBadgeState() {
      try {
        const stored = window.sessionStorage.getItem(this.badgeStorageKey);

        if (stored !== null) {
          const seen = Number(stored);
          this.lastSeenUnreadCount = Number.isFinite(seen) && seen >= 0 ? seen : null;
        }

        // Si el usuario leyó notificaciones desde otra vista, ajustamos el
        // contador visto para que las próximas nuevas sí se destaquen.
        if (this.lastSeenUnreadCount !== null && this.unreadNotificationsCount < this.lastSeenUnreadCount) {
          this.lastSeenUnreadCount = this.unreadNotificationsCount;
          window.sessionStorage.setItem(this.badgeStorageKey, String(this.lastSeenUnreadCount));
        }
      } catch (error) {
        this.lastSeenUnreadCount = null;
      }
    },
    markBadgeAsSeen(syncOthers = false) {
      // Al igual que Facebook, el contador desaparece al abrir la campana,
      // pero las notificaciones no leídas siguen marcadas dentro del panel.
      this.lastSeenUnreadCount = this.unreadNotificationsCount;

      try {
        window.sessionStorage.setItem(this.badgeStorageKey, String(this.lastSeenUnreadCount));
      } catch (error) {
        // Sin sessionStorage el contador simplemente se oculta en esta vista.
      }

      if (syncOthers) {
        // Sincroniza la otra campana (vista móvil/escritorio).
        window.dispatchEvent(new CustomEvent('notifications-badge-seen', {
          detail: { count: this.lastSeenUnreadCount },
        }));
      }
    },
    handleBadgeSeen(event) {
      const count = Number(event?.detail?.count);

      if (Number.isFinite(count) && count >= 0) {
        this.lastSeenUnreadCount = count;
      }
    },
    setCategory(category) {
      if (this.activeCategory === category) return;

      this.activeCategory = category;
      this.loadNotifications();
    },
    async loadNotifications() {
      this.loading = true;

      try {
        const { data } = await axios.get(route('notifications.dropdown'), {
          params: this.activeCategory ? { category: this.activeCategory } : {},
        });

        this.items = data.notifications ?? [];
        this.serverCategories = data.categories ?? [];
      } catch (error) {
        ElMessage.error('No se pudieron cargar las notificaciones.');
      } finally {
        this.loading = false;
      }
    },
    markNotificationRead(notification) {
      if (!this.isUnread(notification)) return;

      this.readLocally.push(notification.id);
      this.markBadgeAsSeen();

      axios.patch(route('notifications.read', notification.id)).catch(() => {
        this.readLocally = this.readLocally.filter((id) => id !== notification.id);
        ElMessage.error('No se pudo marcar la notificación como vista.');
      });
    },
    async markSelectedAsRead() {
      const ids = this.selectedNotifications.filter((id) => {
        const notification = this.displayNotifications.find((item) => item.id === id);

        return notification && this.isUnread(notification);
      });

      if (!ids.length) return;

      this.readLocally.push(...ids);
      this.markBadgeAsSeen();

      try {
        await axios.post(route('notifications.read-selected'), { ids });
        this.selectedNotifications = [];
      } catch (error) {
        this.readLocally = this.readLocally.filter((id) => !ids.includes(id));
        ElMessage.error('No se pudieron marcar las notificaciones como vistas.');
      }
    },
    async markAllAsRead() {
      if (this.unreadNotificationsCount === 0) return;

      this.loading = true;

      try {
        await axios.post(route('notifications.read-all'), { general_only: true });

        const now = new Date().toISOString();

        this.items = this.displayNotifications.map((notification) => ({
          ...notification,
          read_at: notification.read_at ?? now,
        }));
        this.serverCategories = this.categoryList.map((category) => ({ ...category, unread: 0 }));
        this.readLocally = [];
        this.selectedNotifications = [];
        this.markBadgeAsSeen();
      } catch (error) {
        ElMessage.error('No se pudieron marcar todas las notificaciones como vistas.');
      } finally {
        this.loading = false;
      }
    },
    openAllNotifications() {
      this.closeDropdown();
      router.visit(route('notifications.index', this.activeCategory ? { category: this.activeCategory } : {}));
    },
    handleNotificationClick(notification) {
      this.markNotificationRead(notification);

      const url = this.resolveNotificationUrl(notification.data.url);

      if (url !== '#') {
        router.visit(url);
      }
      this.closeDropdown();
    },
    // Las notificaciones generadas por comandos (cron) pueden traer una URL absoluta con un
    // APP_URL distinto al host actual. Usamos solo la ruta para navegar siempre en el host actual.
    resolveNotificationUrl(url) {
      if (!url || url === '#') return '#';
      try {
        const parsed = new URL(url, window.location.origin);
        return parsed.pathname + parsed.search + parsed.hash;
      } catch (e) {
        return url;
      }
    },
    async deleteNotification(notificationId) {
      try {
        await axios.delete(route('notifications.destroy', notificationId));
        this.items = this.displayNotifications.filter((notification) => notification.id !== notificationId);
        this.selectedNotifications = this.selectedNotifications.filter((id) => id !== notificationId);
        this.loadNotifications();
      } catch (error) {
        ElMessage.error('No se pudo eliminar la notificación.');
      }
    },
    async deleteSelected() {
      if (this.selectedNotifications.length === 0) return;

      const ids = [...this.selectedNotifications];

      try {
        await axios.post(route('notifications.destroy-selected'), { ids });
        this.items = this.displayNotifications.filter((notification) => !ids.includes(notification.id));
        this.selectedNotifications = [];
        this.loadNotifications();
      } catch (error) {
        ElMessage.error('No se pudieron eliminar las notificaciones seleccionadas.');
      }
    },
    formatTimeAgo(dateString) {
      return formatDistanceToNow(new Date(dateString), { addSuffix: true, locale: es });
    },
    categoryIcon(key) {
      return {
        ventas: 'fa-solid fa-cash-register',
        produccion: 'fa-solid fa-industry',
        diseno: 'fa-solid fa-palette',
        requisiciones: 'fa-solid fa-clipboard-list',
        otros: 'fa-solid fa-bell',
      }[key] ?? 'fa-solid fa-bell';
    },
    categoryFilterClass(key) {
      const activeClasses = {
        ventas: 'border-emerald-600 bg-emerald-600 text-white hover:bg-emerald-700 dark:border-emerald-500 dark:bg-emerald-700 dark:hover:bg-emerald-600',
        produccion: 'border-amber-600 bg-amber-500 text-white hover:bg-amber-600 dark:border-amber-500 dark:bg-amber-600 dark:hover:bg-amber-500',
        diseno: 'border-fuchsia-600 bg-fuchsia-600 text-white hover:bg-fuchsia-700 dark:border-fuchsia-500 dark:bg-fuchsia-700 dark:hover:bg-fuchsia-600',
        requisiciones: 'border-sky-600 bg-sky-600 text-white hover:bg-sky-700 dark:border-sky-500 dark:bg-sky-700 dark:hover:bg-sky-600',
        otros: 'border-violet-600 bg-violet-600 text-white hover:bg-violet-700 dark:border-violet-500 dark:bg-violet-700 dark:hover:bg-violet-600',
      };
      const inactiveClasses = {
        ventas: 'border-emerald-300 bg-emerald-100 text-emerald-900 hover:bg-emerald-200 dark:border-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-200 dark:hover:bg-emerald-900/70',
        produccion: 'border-amber-300 bg-amber-100 text-amber-900 hover:bg-amber-200 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200 dark:hover:bg-amber-900/70',
        diseno: 'border-fuchsia-300 bg-fuchsia-100 text-fuchsia-900 hover:bg-fuchsia-200 dark:border-fuchsia-700 dark:bg-fuchsia-950/60 dark:text-fuchsia-200 dark:hover:bg-fuchsia-900/70',
        requisiciones: 'border-sky-300 bg-sky-100 text-sky-900 hover:bg-sky-200 dark:border-sky-700 dark:bg-sky-950/60 dark:text-sky-200 dark:hover:bg-sky-900/70',
        otros: 'border-violet-300 bg-violet-100 text-violet-900 hover:bg-violet-200 dark:border-violet-700 dark:bg-violet-950/60 dark:text-violet-200 dark:hover:bg-violet-900/70',
      };

      return this.activeCategory === key
        ? activeClasses[key] ?? activeClasses.otros
        : inactiveClasses[key] ?? inactiveClasses.otros;
    },
    categoryTheme(key) {
      return {
        ventas: {
          avatar: 'from-emerald-400 to-emerald-600',
          ring: 'ring-emerald-500 dark:ring-emerald-400',
        },
        produccion: {
          avatar: 'from-amber-400 to-orange-600',
          ring: 'ring-amber-500 dark:ring-amber-400',
        },
        diseno: {
          avatar: 'from-fuchsia-400 to-purple-600',
          ring: 'ring-fuchsia-500 dark:ring-fuchsia-400',
        },
        requisiciones: {
          avatar: 'from-sky-400 to-blue-600',
          ring: 'ring-sky-500 dark:ring-sky-400',
        },
        otros: {
          avatar: 'from-slate-400 to-slate-600',
          ring: 'ring-slate-500 dark:ring-slate-400',
        },
      }[key] ?? {
        avatar: 'from-slate-400 to-slate-600',
        ring: 'ring-slate-500 dark:ring-slate-400',
      };
    },
    toneTheme(tone) {
      return {
        pending: 'from-amber-400 to-amber-600',
        alert: 'from-yellow-400 to-orange-500',
        success: 'from-lime-400 to-green-600',
        danger: 'from-red-400 to-red-600',
        neutral: 'from-slate-400 to-slate-600',
        logistics: 'from-sky-400 to-blue-600',
        other: 'from-fuchsia-400 to-purple-600',
      }[tone] ?? 'from-fuchsia-400 to-purple-600';
    },
    avatarInitials(notification) {
      const source = notification.actor?.name
        || notification.data?.title
        || notification.category_label
        || 'N';
      const parts = String(source).trim().split(/\s+/).filter(Boolean);

      if (!parts.length) return 'N';
      if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();

      return (parts[0][0] + parts[1][0]).toUpperCase();
    },
  },
};
</script>