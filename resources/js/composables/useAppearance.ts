import type { ComputedRef, Ref } from 'vue';
import { computed, onMounted, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type TableDensity = 'comfortable' | 'compact';

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: Appearance) => void;
    tableDensity: Ref<TableDensity>;
    updateTableDensity: (value: TableDensity) => void;
    reducedMotion: Ref<boolean>;
    updateReducedMotion: (value: boolean) => void;
};

const TABLE_DENSITY_KEY = 'prism_table_density';
const REDUCED_MOTION_KEY = 'prism_reduced_motion';

export function applyDisplayPreferences(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const savedDensity = localStorage.getItem(TABLE_DENSITY_KEY);

    if (savedDensity === 'compact') {
        document.documentElement.dataset.density = 'compact';
    } else {
        delete document.documentElement.dataset.density;
    }

    const savedReducedMotion = localStorage.getItem(REDUCED_MOTION_KEY);

    if (savedReducedMotion === 'true') {
        document.documentElement.dataset.reducedMotion = 'true';
    } else {
        delete document.documentElement.dataset.reducedMotion;
    }
}

export function updateTheme(value: Appearance): void {
    if (typeof window === 'undefined') {
        return;
    }

    if (value === 'system') {
        const mediaQueryList = window.matchMedia(
            '(prefers-color-scheme: dark)',
        );
        const systemTheme = mediaQueryList.matches ? 'dark' : 'light';

        document.documentElement.classList.toggle(
            'dark',
            systemTheme === 'dark',
        );
    } else {
        document.documentElement.classList.toggle('dark', value === 'dark');
    }
}

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;

    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const getStoredAppearance = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem('appearance') as Appearance | null;
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const handleSystemThemeChange = () => {
    const currentAppearance = getStoredAppearance();

    updateTheme(currentAppearance || 'system');
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    // Initialize theme from saved preference or default to system...
    const savedAppearance = getStoredAppearance();
    updateTheme(savedAppearance || 'system');
    applyDisplayPreferences();

    // Set up system theme change listener...
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

const appearance = ref<Appearance>('system');
const tableDensity = ref<TableDensity>('comfortable');
const reducedMotion = ref<boolean>(false);

/*
 * The OS colour preference is only known in the browser. It starts as `false`, exactly
 * what the server renders with, and is read after mount. Reading it during render made
 * the first client render differ from the server HTML; that hydration mismatch corrupted
 * Vue's DOM tracking and later Inertia visits stopped rendering until a full reload.
 */
const systemPrefersDark = ref(false);
let systemPreferenceListenerAttached = false;

function syncSystemPreference(): void {
    systemPrefersDark.value = prefersDark();
}

export function useAppearance(): UseAppearanceReturn {
    onMounted(() => {
        const savedAppearance = localStorage.getItem(
            'appearance',
        ) as Appearance | null;

        if (savedAppearance) {
            appearance.value = savedAppearance;
        }

        const savedDensity = localStorage.getItem(TABLE_DENSITY_KEY);
        tableDensity.value =
            savedDensity === 'compact' ? 'compact' : 'comfortable';

        reducedMotion.value =
            localStorage.getItem(REDUCED_MOTION_KEY) === 'true';

        applyDisplayPreferences();
        syncSystemPreference();

        if (!systemPreferenceListenerAttached) {
            mediaQuery()?.addEventListener('change', syncSystemPreference);
            systemPreferenceListenerAttached = true;
        }
    });

    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        if (appearance.value === 'system') {
            return systemPrefersDark.value ? 'dark' : 'light';
        }

        return appearance.value;
    });

    function updateAppearance(value: Appearance) {
        appearance.value = value;

        // Store in localStorage for client-side persistence...
        localStorage.setItem('appearance', value);

        // Store in cookie for SSR...
        setCookie('appearance', value);

        updateTheme(value);
    }

    function updateTableDensity(value: TableDensity): void {
        tableDensity.value = value;
        localStorage.setItem(TABLE_DENSITY_KEY, value);
        applyDisplayPreferences();
    }

    function updateReducedMotion(value: boolean): void {
        reducedMotion.value = value;
        localStorage.setItem(REDUCED_MOTION_KEY, value ? 'true' : 'false');
        applyDisplayPreferences();
    }

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
        tableDensity,
        updateTableDensity,
        reducedMotion,
        updateReducedMotion,
    };
}
