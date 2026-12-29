import { component } from './alpine';

component('captcha', () => ({
    failed: false,

    init() {
        import('./altcha').catch(() => {
            this.failed = true;
        });
    },

    update(event) {
        const { state, payload } = event.detail;

        this.failed = state === 'error';
        this.$wire.$set('captcha', state === 'verified' ? payload : '', false);
    },

    reset() {
        this.$refs.widget.reset();
    },
}));
