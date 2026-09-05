@scoped(['app/Livewire/**', 'resources/views/**'])
# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it.
- Валидируй ввод в самом компоненте атрибутами `#[Validate]`, права проверяй Policy или middleware, а бизнес-операцию выполняй классом из `app/Actions`. Классы Actions прав не проверяют и формат ввода не валидируют.
- У Livewire-компонента нет конструктора: зависимости получай параметрами `boot()`, `mount()` или метода-действия — их вызывает контейнер. Фасады и хелперы вроде `auth()` и `request()` не используй.
@endscoped
