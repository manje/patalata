<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Usuarios y roles</h2></x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="alert alert-error mb-4">{{ $errors->first() }}</div>@endif
            <div class="bg-white shadow rounded overflow-x-auto">
                <table class="table w-full">
                    <thead><tr><th>ID</th><th>Nombre</th><th>Email</th><th>Slug</th><th>Rol</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td>{{ $user->id }}</td><td>{{ $user->name }}</td><td>{{ $user->email }}</td><td>{{ $user->slug }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.users.role', $user) }}" class="flex gap-2 items-center">
                                    @csrf @method('PUT')
                                    <select name="role" class="border-gray-300 rounded-md shadow-sm text-sm">
                                        @foreach ($roles as $role)
                                            <option value="{{ $role }}" @selected($user->role === $role)>{{ $role }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-xs btn-primary">Guardar</button>
                                </form>
                            </td>
                            <td></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
