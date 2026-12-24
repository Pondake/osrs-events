import { computed } from 'vue';

import { GUIDE_LINKS } from '@/Support/guides';
import { useCurrentPage } from '@/Support/pageState';

/** The guides this visitor can open; Battleship joins once its beta does. */
export function useGuides() {
    const page = useCurrentPage();

    const battleshipOpen = computed(() => Boolean(page.value.props?.site?.battleshipGuide));
    const guideLinks = computed(() => GUIDE_LINKS.filter((link) => link.key !== 'battleship' || battleshipOpen.value));

    return { guideLinks, battleshipOpen };
}
