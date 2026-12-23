import { onBeforeUnmount, onMounted, ref } from 'vue';

const QUERY = '(max-width: 639px)';

/** Below Tailwind's `sm`. False on the server, so never decide markup that is rendered there with it. */
export function usePhone() {
    const isPhone = ref(typeof window !== 'undefined' && window.matchMedia(QUERY).matches);
    let query;
    const update = () => {
        isPhone.value = query.matches;
    };

    onMounted(() => {
        query = window.matchMedia(QUERY);
        update();
        query.addEventListener('change', update);
    });
    onBeforeUnmount(() => query?.removeEventListener('change', update));

    return isPhone;
}
