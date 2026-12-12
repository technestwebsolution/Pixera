import { ref, reactive } from 'vue';

const preferenceKey = 'pixera.ui.sidebar.v1';
const groups = ['STUDIO', 'SALES', 'WORKSPACE', 'AI', 'TEAM'];

export function useSidebarPreferences(storage) {
    if (storage === undefined) {
        try { storage = globalThis.localStorage; } catch { storage = null; }
    }

    let saved = {};
    try { saved = JSON.parse(storage?.getItem(preferenceKey) || '{}') || {}; } catch { saved = {}; }

    const collapsed = ref(saved.collapsed === true);
    const expanded = reactive(Object.fromEntries(
        groups.map(key => [key, saved.groups?.[key] !== false]),
    ));

    function persist() {
        try {
            storage?.setItem(preferenceKey, JSON.stringify({
                collapsed: collapsed.value,
                groups: { ...expanded },
            }));
        } catch { /* Preferences never block navigation. */ }
    }

    function toggleCollapsed() {
        collapsed.value = !collapsed.value;
        persist();
    }

    function toggleGroup(group) {
        if (!groups.includes(group)) return;
        expanded[group] = !expanded[group];
        persist();
    }

    return { collapsed, expanded, toggleCollapsed, toggleGroup };
}
