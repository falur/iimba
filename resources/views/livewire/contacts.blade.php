<div class="space-y-8 py-6 sm:py-10">
<div class="space-y-5">
    <x-badge text="Всегда на связи" color="indigo" light round />
    <h1 class="text-4xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-6xl">Контакты и реквизиты</h1>
</div>
<div class="rounded-3xl border border-white/70 bg-white/65 p-6 leading-relaxed text-slate-700 shadow-xl shadow-indigo-950/5 backdrop-blur-2xl dark:border-white/20 dark:bg-slate-950/45 dark:text-zinc-300 sm:p-9">

    <p class="my-3">
        Сервис «ИИмба» по адресу иимба.рф оказывает индивидуальный предприниматель
        Енакаев Ильдар Хасянович.
    </p>

    <h2 class="mt-10 mb-3 text-lg font-semibold text-zinc-900 dark:text-zinc-100">Обращения</h2>

    <p class="my-3">
        Адрес электронной почты:
        <a href="mailto:info@иимба.рф" class="text-zinc-900 dark:text-zinc-100 underline underline-offset-2 hover:no-underline">info@иимба.рф</a>
    </p>

    <p class="my-3">
        Сервис работает круглосуточно и без выходных. Обращения принимаются в любое время,
        ответы направляются в рабочие дни в сроки, установленные документами сервиса.
    </p>

    <p class="my-3">
        На этот адрес принимаются претензии по списаниям, заявления о возврате неиспользованного
        остатка баланса, требования по недостаткам услуги и обращения по обработке персональных
        данных. Сроки ответа указаны в
        <a href="{{ route('legal.terms') }}" wire:navigate class="text-zinc-900 dark:text-zinc-100 underline underline-offset-2 hover:no-underline">условиях использования</a>
        и в
        <a href="{{ route('legal.personal-data') }}" wire:navigate class="text-zinc-900 dark:text-zinc-100 underline underline-offset-2 hover:no-underline">политике обработки персональных данных</a>.
    </p>

    <h2 class="mt-10 mb-3 text-lg font-semibold text-zinc-900 dark:text-zinc-100">Реквизиты</h2>

    <div class="my-4 overflow-x-auto rounded-xl">
        <table class="w-full border-collapse text-sm">
            <tbody>
                <tr>
                    <td class="border border-zinc-200 px-3 py-2 align-top font-medium text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">Исполнитель</td>
                    <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                        Индивидуальный предприниматель Енакаев Ильдар Хасянович
                    </td>
                </tr>
                <tr>
                    <td class="border border-zinc-200 px-3 py-2 align-top font-medium text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">ОГРНИП</td>
                    <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">319619600193607</td>
                </tr>
                <tr>
                    <td class="border border-zinc-200 px-3 py-2 align-top font-medium text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">ИНН</td>
                    <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">616614532321</td>
                </tr>
                <tr>
                    <td class="border border-zinc-200 px-3 py-2 align-top font-medium text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">Дата регистрации</td>
                    <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">3 октября 2019 года</td>
                </tr>
                <tr>
                    <td class="border border-zinc-200 px-3 py-2 align-top font-medium text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">Регистрирующий орган</td>
                    <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                        Межрайонная инспекция Федеральной налоговой службы № 26 по Ростовской области
                    </td>
                </tr>
                <tr>
                    <td class="border border-zinc-200 px-3 py-2 align-top font-medium text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">Адрес</td>
                    <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                        г. Ростов-на-Дону, ул. Думенко, д. 7/9, кв. 2
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="mt-10 text-sm text-zinc-500 dark:text-zinc-400">
        Цены на услуги — на странице
        <a href="{{ route('prices') }}" wire:navigate class="text-zinc-900 dark:text-zinc-100 underline underline-offset-2 hover:no-underline">цен</a>.
    </p>
    </div>
</div>
