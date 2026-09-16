/**
 * Адаптер генераций поверх JSON-контура приложения. Это код приложения:
 * пакет редактора о наших адресах ничего не знает и получает адаптер аргументом.
 */

const routes = {
    models: '/app/editor/image-models',
    generations: '/app/editor/image-generations',
    estimate: '/app/editor/image-generations/estimate',
};

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

/** Разбирает отказ контура в причину, которую панель покажет пользователю. */
async function describeFailure(response) {
    if (response.status === 419) {
        return 'Страница устарела: обновите её и повторите.';
    }

    try {
        const body = await response.json();

        if (typeof body.message === 'string' && body.message !== '') {
            return body.message;
        }
    } catch {
        // Тело ответа не разобралось — причина останется общей.
    }

    return `Сервер ответил ${response.status}.`;
}

async function request(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        ...options,
    });

    if (!response.ok) {
        throw new Error(await describeFailure(response));
    }

    return response.json();
}

/**
 * Собирает адаптер для плагина генераций.
 */
export function createGenerationsAdapter() {
    return {
        listModels: async (mode) => {
            const { models } = await request(`${routes.models}?mode=${encodeURIComponent(mode)}`);

            return models;
        },
        listGenerations: (cursor) =>
            request(
                cursor === null
                    ? routes.generations
                    : `${routes.generations}?cursor=${encodeURIComponent(cursor)}`,
            ),
        estimatePrice: (generationRequest) =>
            request(routes.estimate, { method: 'POST', body: JSON.stringify(generationRequest) }),
        startGeneration: (generationRequest) =>
            request(routes.generations, { method: 'POST', body: JSON.stringify(generationRequest) }),
        getGeneration: (id) => request(`${routes.generations}/${id}`),
    };
}
