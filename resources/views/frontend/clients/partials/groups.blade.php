            @foreach ($groups as $group)
                <form class="settings-form" action="{{ route('api.clients.groups.update', $group->id) }}" method="post" data-api-form data-method="PATCH" data-reload>
                    <label>Group name <input name="name" value="{{ $group->name }}" maxlength="150" required></label>
                    <x-button>Rename</x-button>
                    <p role="status" data-form-status></p>
                </form>
                <form class="settings-form" action="{{ route('api.clients.groups.destroy', $group->id) }}" method="post" data-api-form data-method="DELETE" data-reload data-confirm="Delete this group? Its clients will remain in the directory.">
                    <x-button>Remove group</x-button>
                    <p role="status" data-form-status></p>
                </form>
            @endforeach
            <form class="settings-form" action="{{ route('api.clients.groups.store') }}" method="post" data-api-form data-reload>
                <x-forms.input label="New group name" name="name" maxlength="150" required />
                <x-button>Add group</x-button>
                <p role="status" data-form-status></p>
            </form>
