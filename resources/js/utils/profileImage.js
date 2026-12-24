import { reactive } from 'vue';

// Own profile picture URL shared by Settings (writes it) and the top bar (reads it), so the avatar changes at once.
export const profileImageState = reactive({ url: null });
