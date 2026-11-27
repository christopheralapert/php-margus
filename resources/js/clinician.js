export default (initial = [], procedures = [], notes = {}, removeLabel = '') => ({
    selected: initial,
    procedures,
    notes,
    removeLabel,
    choice: '',
    submitting: false,
    startSubmission(event) {
        if (this.submitting) {
            event.preventDefault();
            return;
        }
        this.submitting = true;
    },
    canAdd(slug) {
        return !!slug && !this.selected.includes(slug) && this.selected.length < 5;
    },
    add(slug) {
        if (this.canAdd(slug)) this.selected.push(slug);
    },
    remove(slug) {
        this.selected = this.selected.filter((item) => item !== slug);
    },
    nameFor(slug) {
        return this.procedures.find((item) => item.slug === slug)?.name ?? slug;
    },
});
