<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Territorios</h2>
                <p class="text-xs text-gray-500">{{ $total }} territorios en total · mostrando primero los territorios sin padre</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.territories.import-spain') }}" class="inline" onsubmit="return confirm('¿Importar comunidades, provincias y municipios de España desde GeoBoundaries?')">
                    @csrf
                    <button class="btn btn-ghost btn-sm">Importar España</button>
                </form>
                <form method="POST" action="{{ route('admin.territories.import-countries') }}" class="inline" onsubmit="return confirm('¿Importar todos los países del mundo? Se omitirán los que ya existan.')">
                    @csrf
                    <button class="btn btn-ghost btn-sm">Importar países</button>
                </form>
                <a href="{{ route('admin.territories.create') }}" class="btn btn-primary btn-sm">Nuevo territorio</a>
            </div>
        </div>
    </x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            @php
                $spainImportStatus = \Illuminate\Support\Facades\Cache::get(\App\Services\Geo\SpainTerritoryImporter::STATUS_CACHE_KEY);
            @endphp
            @if (is_array($spainImportStatus))
                <div class="alert mb-4 text-sm {{ ($spainImportStatus['status'] ?? '') === 'error' ? 'alert-error' : 'alert-info' }}">
                    <strong>Importación España:</strong> {{ $spainImportStatus['status'] ?? '' }}
                    @if (!empty($spainImportStatus['message'])) — {{ $spainImportStatus['message'] }} @endif
                    @if (!empty($spainImportStatus['counts']))
                        @php $c = $spainImportStatus['counts']; @endphp
                        — {{ $c['countries'] ?? 0 }} país, {{ $c['regions'] ?? 0 }} comunidades, {{ $c['subregions'] ?? 0 }} provincias, {{ $c['cities'] ?? 0 }} municipios
                    @endif
                </div>
            @endif
            @php
                $countriesImportStatus = \Illuminate\Support\Facades\Cache::get(\App\Services\Geo\WorldCountriesImporter::STATUS_CACHE_KEY);
            @endphp
            @if (is_array($countriesImportStatus))
                <div class="alert mb-4 text-sm {{ ($countriesImportStatus['status'] ?? '') === 'error' ? 'alert-error' : 'alert-info' }}">
                    <strong>Importación países:</strong> {{ $countriesImportStatus['status'] ?? '' }}
                    @if (!empty($countriesImportStatus['message'])) — {{ $countriesImportStatus['message'] }} @endif
                    @if (!empty($countriesImportStatus['counts']))
                        @php $c2 = $countriesImportStatus['counts']; @endphp
                        — {{ $c2['created'] ?? 0 }} nuevos, {{ $c2['skipped'] ?? 0 }} omitidos, {{ $c2['duplicates'] ?? 0 }} duplicados
                    @endif
                </div>
            @endif

            @if ($roots->isEmpty())
                <div class="bg-white shadow rounded p-6 text-gray-500">No hay territorios todavía.</div>
            @else
                <div class="bg-white shadow rounded p-4" id="territory-tree" data-csrf="{{ csrf_token() }}">
                    <ul class="space-y-1">
                        @foreach ($roots as $root)
                            <li class="territory-node" data-id="{{ $root->id }}" data-children-url="{{ route('admin.territories.children', $root) }}" data-loaded="0">
                                <div class="tree-row flex items-start gap-2 rounded px-2 py-2 hover:bg-gray-50">
                                    @if ($root->children_count > 0)
                                        <button type="button" class="territory-expand mt-0.5 inline-flex h-5 w-5 items-center justify-center rounded text-xs text-gray-500 hover:bg-gray-200" aria-label="Mostrar territorios hijos">▸</button>
                                    @else
                                        <span class="inline-block h-5 w-5"></span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <span class="font-medium text-gray-800">{{ $root->name }}</span>
                                        <span class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-600">{{ $root->kind }}</span>
                                        @if ($root->geoname_id)<span class="ml-1 text-[11px] text-gray-500">GeoNames {{ $root->geoname_id }}</span>@endif
                                        <span class="ml-1 rounded px-1.5 py-0.5 text-[11px] {{ $root->locationType() === 'none' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $root->locationTypeLabel() }}</span>
                                        @if ($root->location_source)<span class="ml-1 text-[11px] text-gray-500">{{ $root->location_source }}</span>@endif
                                        @if ($root->license)<span class="ml-1 text-[11px] text-gray-400">{{ $root->license }}</span>@endif
                                        <div class="text-xs text-gray-400">{{ $root->slug }}</div>
                                    </div>
                                    <div class="flex shrink-0 gap-1">
                                        <a href="{{ route('admin.territories.edit', $root) }}" class="btn btn-xs btn-primary">Editar</a>
                                        <form method="POST" action="{{ route('admin.territories.destroy', $root) }}" class="inline" onsubmit="return confirm('¿Eliminar territorio?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-xs btn-error">Eliminar</button>
                                        </form>
                                    </div>
                                </div>
                                <ul class="tree-children ml-5 hidden border-l border-gray-200 pl-3"></ul>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const tree = document.getElementById('territory-tree');
            if (!tree) return;
            const csrf = tree.dataset.csrf;

            function span(text, className) {
                const el = document.createElement('span');
                el.className = className;
                el.textContent = text;
                return el;
            }

            function createNode(child) {
                const li = document.createElement('li');
                li.className = 'territory-node';
                li.dataset.id = child.id;
                li.dataset.childrenUrl = child.children_url;
                li.dataset.loaded = '0';

                const row = document.createElement('div');
                row.className = 'tree-row flex items-start gap-2 rounded px-2 py-2 hover:bg-gray-50';

                if (child.has_children) {
                    const toggle = document.createElement('button');
                    toggle.type = 'button';
                    toggle.className = 'territory-expand mt-0.5 inline-flex h-5 w-5 items-center justify-center rounded text-xs text-gray-500 hover:bg-gray-200';
                    toggle.setAttribute('aria-label', 'Mostrar territorios hijos');
                    toggle.textContent = '▸';
                    row.appendChild(toggle);
                } else {
                    const spacer = document.createElement('span');
                    spacer.className = 'inline-block h-5 w-5';
                    row.appendChild(spacer);
                }

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-1';
                info.appendChild(span(child.name, 'font-medium text-gray-800'));
                info.appendChild(span(child.kind, 'ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-600'));
                if (child.geoname_id) {
                    info.appendChild(span('GeoNames ' + child.geoname_id, 'ml-1 text-[11px] text-gray-500'));
                }
                const locationClass = child.location_type === 'none'
                    ? 'ml-1 rounded px-1.5 py-0.5 text-[11px] bg-amber-100 text-amber-700'
                    : 'ml-1 rounded px-1.5 py-0.5 text-[11px] bg-emerald-100 text-emerald-700';
                info.appendChild(span(child.location || '', locationClass));
                if (child.location_source) {
                    info.appendChild(span(child.location_source, 'ml-1 text-[11px] text-gray-500'));
                }
                if (child.license) {
                    info.appendChild(span(child.license, 'ml-1 text-[11px] text-gray-400'));
                }
                const slug = document.createElement('div');
                slug.className = 'text-xs text-gray-400';
                slug.textContent = child.slug;
                info.appendChild(slug);
                row.appendChild(info);

                const actions = document.createElement('div');
                actions.className = 'flex shrink-0 gap-1';
                const edit = document.createElement('a');
                edit.href = child.edit_url;
                edit.className = 'btn btn-xs btn-primary';
                edit.textContent = 'Editar';
                actions.appendChild(edit);

                const form = document.createElement('form');
                form.method = 'POST';
                form.action = child.delete_url;
                form.className = 'inline';
                form.addEventListener('submit', function (event) {
                    if (!confirm('¿Eliminar territorio?')) event.preventDefault();
                });
                const token = document.createElement('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = csrf;
                form.appendChild(token);
                const method = document.createElement('input');
                method.type = 'hidden';
                method.name = '_method';
                method.value = 'DELETE';
                form.appendChild(method);
                const del = document.createElement('button');
                del.className = 'btn btn-xs btn-error';
                del.textContent = 'Eliminar';
                form.appendChild(del);
                actions.appendChild(form);
                row.appendChild(actions);

                li.appendChild(row);
                const childrenUl = document.createElement('ul');
                childrenUl.className = 'tree-children ml-5 hidden border-l border-gray-200 pl-3';
                li.appendChild(childrenUl);
                return li;
            }

            tree.addEventListener('click', async function (event) {
                const toggle = event.target.closest('.territory-expand');
                if (!toggle) return;
                const node = toggle.closest('.territory-node');
                const childrenUl = node ? node.querySelector(':scope > .tree-children') : null;
                if (!node || !childrenUl) return;

                if (node.dataset.loaded === '1') {
                    const isHidden = childrenUl.classList.toggle('hidden');
                    toggle.textContent = isHidden ? '▸' : '▾';
                    return;
                }

                toggle.disabled = true;
                toggle.textContent = '…';
                try {
                    const response = await fetch(node.dataset.childrenUrl, { headers: { 'Accept': 'application/json' } });
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    const data = await response.json();
                    const children = data.children || [];
                    childrenUl.innerHTML = '';
                    children.forEach(function (child) {
                        childrenUl.appendChild(createNode(child));
                    });
                    node.dataset.loaded = '1';
                    if (children.length > 0) {
                        childrenUl.classList.remove('hidden');
                        toggle.textContent = '▾';
                    } else {
                        toggle.textContent = '▸';
                    }
                } catch (error) {
                    alert('No se pudieron cargar los territorios hijos: ' + error.message);
                    toggle.textContent = '▸';
                } finally {
                    toggle.disabled = false;
                }
            });
        });
    </script>
</x-app-layout>
