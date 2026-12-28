<span class="badge whitespace-nowrap {{ $active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
    <span class="w-1.5 h-1.5 rounded-full {{ $active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
    {{ __($active ? 'app.active' : 'app.inactive') }}
</span>
