const filled = (value) => value !== null && value !== undefined && String(value).trim() !== '';

export default function generationSubmit(wire) {
    return {
        config: {},
        uploads: [],
        uploadError: '',
        previousErrors: {},
        errorValues: {},
        sourceSignature: null,
        init() {
            this.readConfig();
            this.observer = new MutationObserver(() => this.readConfig());
            this.observer.observe(this.$el, { attributes: true, attributeFilter: ['data-config'] });
        },
        destroy() {
            this.observer.disconnect();
        },
        value(field) {
            return field.split('.').reduce((value, key) => value?.[key], wire);
        },
        readConfig() {
            const config = JSON.parse(this.$el.dataset.config);
            for (const [field, messages] of Object.entries(config.errors)) {
                if (JSON.stringify(messages) !== JSON.stringify(this.previousErrors[field])) {
                    this.errorValues[field] = JSON.stringify(this.value(field));
                }
            }
            this.previousErrors = config.errors;
            this.config = config;
        },
        upload(event, status) {
            if (event.target.closest('[wire\\:id]') !== this.$el.closest('[wire\\:id]')) return;
            const field = event.detail?.property ?? 'sourceFile';
            this.uploads = this.uploads.filter((name) => name !== field);
            if (status === 'start') this.uploads.push(field);
            this.uploadError = status === 'error' ? 'Не удалось загрузить файл. Попробуйте ещё раз.' : '';
        },
        sourceChanged() {
            const signature = JSON.stringify([this.value('sourceFile'), this.value('sourceGenerationId')]);
            if (this.sourceSignature !== signature) this.uploadError = '';
            this.sourceSignature = signature;
        },
        get uploading() {
            return this.uploads.length > 0;
        },
        blockClick(event) {
            if (this.blocked) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        },
        get blocked() {
            return this.uploading || !!this.uploadError || !!this.missing;
        },
        get missing() {
            if (this.config.unavailable) return 'Выберите доступную модель';
            for (const [field, message] of Object.entries(this.config.required ?? {})) {
                if (!filled(this.value(field))) return message;
            }
            if (this.config.sourceRequired && !filled(this.value('sourceFile')) && !filled(this.value('sourceGenerationId'))) {
                return 'Загрузите или выберите исходный файл';
            }
            return '';
        },
        get issue() {
            if (this.uploadError) return this.uploadError;
            if (this.missing) return this.missing;
            for (const [field, messages] of Object.entries(this.config.errors ?? {})) {
                if (JSON.stringify(this.value(field)) === this.errorValues[field]) return messages[0];
            }
            return '';
        },
        get label() {
            return this.uploading ? 'Загрузка файла…' : this.issue || this.config.label;
        },
    };
}
