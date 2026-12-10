@php
    $statePath = $getStatePath();
    $rows = collect($getState() ?? [])->filter(
        fn (mixed $row): bool => is_array($row)
            && filled($row['module'] ?? null)
            && is_array($row['features'] ?? null)
            && $row['features'] !== [],
    );
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="ssb-role-permissions-table"
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            moduleIsFullySelected(moduleIndex) {
                const features = this.state?.[moduleIndex]?.features ?? [];

                return features.length > 0 && features.every((feature) => {
                    const options = Object.keys(feature.access_options ?? {});
                    const selected = (feature.access ?? []).map((permissionId) => String(permissionId));

                    return options.length > 0 && options.every((permissionId) => selected.includes(String(permissionId)));
                });
            },
            toggleModule(moduleIndex, isSelected) {
                const module = this.state?.[moduleIndex];

                if (! module) {
                    return;
                }

                module.features = (module.features ?? []).map((feature) => ({
                    ...feature,
                    access: isSelected ? Object.keys(feature.access_options ?? {}) : [],
                }));
            },
        }"
    >
        <div class="ssb-role-permissions-table__scroll">
            <table class="ssb-role-permissions-table__grid">
                <thead>
                    <tr>
                        <th scope="col">Modul Sidebar</th>
                        <th scope="col">Akses Fitur</th>
                        <th scope="col">Semua</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $index => $row)
                        <tr wire:key="role-permission-module-{{ $index }}">
                            <td class="ssb-role-permissions-table__module">
                                {{ $row['module'] }}
                            </td>
                            <td class="ssb-role-permissions-table__access">
                                <div class="ssb-role-permissions-table__features">
                                    @foreach ($row['features'] as $featureIndex => $feature)
                                        @if (filled($feature['feature'] ?? null) && is_array($feature['access_options'] ?? null) && $feature['access_options'] !== [])
                                            <div class="ssb-role-permissions-table__feature">
                                                <span class="ssb-role-permissions-table__feature-name">
                                                    {{ $feature['feature'] }}
                                                </span>
                                                @foreach ($feature['access_options'] as $permissionId => $label)
                                                    <label class="ssb-role-permissions-table__option">
                                                        <input
                                                            type="checkbox"
                                                            value="{{ $permissionId }}"
                                                            x-model="state[{{ $index }}].features[{{ $featureIndex }}].access"
                                                            class="ssb-role-permissions-table__checkbox"
                                                        >
                                                        <span>{{ $label }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                            <td class="ssb-role-permissions-table__all">
                                <label class="ssb-role-permissions-table__toggle">
                                    <input
                                        type="checkbox"
                                        :checked="moduleIsFullySelected({{ $index }})"
                                        x-on:change="toggleModule({{ $index }}, $event.target.checked)"
                                        aria-label="Aktifkan semua akses modul {{ $row['module'] }}"
                                        class="ssb-role-permissions-table__checkbox"
                                    >
                                    <span>Aktifkan semua</span>
                                </label>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-dynamic-component>
