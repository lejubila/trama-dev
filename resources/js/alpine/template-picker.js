/**
 * "Da template" search field: a text input with the results listed below it.
 * Searching and choosing happen on the server; this only handles opening the
 * list and the keyboard.
 */
export default () => ({
    open: false,
    active: -1,
    refocus: false,

    typed() {
        this.open = true;
        this.active = 0;
    },

    close() {
        this.open = false;
        this.active = -1;
    },

    options() {
        return [...(this.$refs.list?.querySelectorAll('[role=option]') ?? [])];
    },

    move(step) {
        const options = this.options();
        if (!options.length) return;
        this.active = this.open ? (this.active + step + options.length) % options.length : 0;
        this.open = true;
        this.$nextTick(() => options[this.active]?.scrollIntoView({ block: 'nearest' }));
    },

    enter() {
        const option = this.open ? this.options()[this.active] : null;
        // While the search is still running the list belongs to the previous
        // text: choosing from it would pick the wrong model.
        if (option && this.$refs.list.dataset.query === this.$refs.input.value) {
            this.choose(Number(option.dataset.id));
        }
    },

    choose(id) {
        this.close();
        this.refocus = true;
        this.$wire.set('templateId', id);
    },

    clear() {
        this.refocus = true;
        this.$wire.set('templateId', null);
    },

    /**
     * The field and the chosen template replace each other: the new element
     * takes the focus as soon as it exists.
     */
    appeared(element) {
        if (!this.refocus) return;
        this.refocus = false;
        this.$nextTick(() => element.focus());
    },
});
