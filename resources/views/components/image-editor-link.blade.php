<a href="{{ route('image-editor') }}" {{ $attributes->class('editor-invite relative inline-flex min-h-10 items-center gap-1.5 overflow-hidden rounded-xl border border-indigo-400/50 bg-linear-to-r from-indigo-600 to-violet-600 px-3 py-2 text-xs font-semibold text-white shadow-md shadow-indigo-500/25 transition hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 sm:text-sm') }}>
    <x-icon name="sparkles" class="editor-invite-stars size-4" />
    <span>Редактор</span>
    <span aria-hidden="true" class="editor-invite-twinkle absolute right-1 top-0 text-[10px]">✦</span>
</a>
