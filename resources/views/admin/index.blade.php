<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Administración</h2></x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <a href="{{ route('admin.territories.index') }}" class="bg-white shadow rounded p-6 hover:bg-gray-50">
                    <div class="text-sm text-gray-500">Territorios</div>
                    <div class="text-3xl font-bold">{{ $territoriesCount }}</div>
                    <div class="text-indigo-600 mt-2">Gestionar territorios →</div>
                </a>
                <a href="{{ route('admin.moderation.index') }}" class="bg-white shadow rounded p-6 hover:bg-gray-50">
                    <div class="text-sm text-gray-500">Moderación</div>
                    <div class="text-3xl font-bold">{{ $moderationCount }}</div>
                    <div class="text-indigo-600 mt-2">Bloquear / silenciar perfiles, publicaciones o instancias →</div>
                </a>
                <a href="{{ route('admin.users.index') }}" class="bg-white shadow rounded p-6 hover:bg-gray-50">
                    <div class="text-sm text-gray-500">Usuarios</div>
                    <div class="text-3xl font-bold">{{ $usersCount }}</div>
                    <div class="text-indigo-600 mt-2">Gestionar roles →</div>
                </a>
            </div>
        </div>
    </div>
</x-app-layout>
