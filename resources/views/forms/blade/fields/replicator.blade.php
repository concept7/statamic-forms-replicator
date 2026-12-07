{{--
    Rows of fields that visitors add and remove. Copy this view to
    resources/views/vendor/statamic/forms/fields/form_replicator.blade.php to style it.

    With a JS driver the rows live in this element's Alpine data as `rows`, so
    markup inside it can use them, for example to show a total.
--}}
@if (isset($js_driver))
    <div data-form-replicator="{{ $handle }}" x-data="{{ $alpine_data }}">
        <template x-for="(row, index) in rows" :key="row._id">
            <fieldset>
                <legend x-text="{{ $alpine_row_label }}"></legend>
                @foreach ($columns as $column)
                    <div>
                        <label :for="{{ $column['alpine_id'] }}">
                            {{ $column['display'] }}
                            @if ($column['required'])<sup aria-hidden="true">*</sup>@endif
                        </label>
                        @if ($column['prepend'])<span>{{ $column['prepend'] }}</span>@endif
                        @if ($column['input'] === 'textarea')
                            <textarea
                                :id="{{ $column['alpine_id'] }}"
                                :name="{{ $column['alpine_name'] }}"
                                x-model="{{ $column['alpine_model'] }}"
                                rows="3"
                                @if ($column['placeholder']) placeholder="{{ $column['placeholder'] }}" @endif
                                @if ($column['character_limit']) maxlength="{{ $column['character_limit'] }}" @endif
                                :aria-invalid="{{ $column['alpine_error'] }} ? 'true' : null"
                                :aria-describedby="{{ $column['alpine_describedby'] }}"
                            ></textarea>
                        @elseif ($column['input'] === 'select')
                            <select
                                :id="{{ $column['alpine_id'] }}"
                                :name="{{ $column['alpine_name'] }}"
                                x-model="{{ $column['alpine_model'] }}"
                                :aria-invalid="{{ $column['alpine_error'] }} ? 'true' : null"
                                :aria-describedby="{{ $column['alpine_describedby'] }}"
                            >
                                <option value="">{{ $column['placeholder'] ?: __('Please select...') }}</option>
                                @foreach ($column['options'] as $option)
                                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        @else
                            <input
                                :id="{{ $column['alpine_id'] }}"
                                :name="{{ $column['alpine_name'] }}"
                                x-model="{{ $column['alpine_model'] }}"
                                type="{{ $column['input'] === 'text' ? $column['input_type'] : $column['input'] }}"
                                @if ($column['placeholder']) placeholder="{{ $column['placeholder'] }}" @endif
                                @if ($column['character_limit']) maxlength="{{ $column['character_limit'] }}" @endif
                                @if ($column['min'] !== null) min="{{ $column['min'] }}" @endif
                                @if ($column['max'] !== null) max="{{ $column['max'] }}" @endif
                                @if ($column['step']) step="{{ $column['step'] }}" @endif
                                :aria-invalid="{{ $column['alpine_error'] }} ? 'true' : null"
                                :aria-describedby="{{ $column['alpine_describedby'] }}"
                            >
                        @endif
                        @if ($column['append'])<span>{{ $column['append'] }}</span>@endif
                        <p
                            x-show="{{ $column['alpine_error'] }}"
                            x-text="{{ $column['alpine_error'] }}"
                            :id="{{ $column['alpine_id'] }} + '-error'"
                        ></p>
                        @if ($column['instructions'])<p :id="{{ $column['alpine_id'] }} + '-instructions'">{{ $column['instructions'] }}</p>@endif
                    </div>
                @endforeach
                <button
                    type="button"
                    x-show="{{ $alpine_can_remove }}"
                    x-on:click="{{ $alpine_remove }}"
                    :aria-label="{{ $alpine_remove_label }}"
                >&times;</button>
            </fieldset>
        </template>
        <button type="button" x-show="{{ $alpine_can_add }}" x-on:click="{{ $alpine_add }}">
            {{ $add_row }}
        </button>
    </div>
@else
    <div data-form-replicator="{{ $handle }}">
        @foreach ($rows as $row)
            <fieldset>
                <legend>{{ $row['label'] }}</legend>
                @foreach ($row['cells'] as $cell)
                    <div>
                        <label for="{{ $cell['id'] }}">
                            {{ $cell['display'] }}
                            @if ($cell['required'])<sup aria-hidden="true">*</sup>@endif
                        </label>
                        @if ($cell['prepend'])<span>{{ $cell['prepend'] }}</span>@endif
                        @if ($cell['input'] === 'textarea')
                            <textarea
                                id="{{ $cell['id'] }}"
                                name="{{ $cell['name'] }}"
                                rows="3"
                                @if ($cell['placeholder']) placeholder="{{ $cell['placeholder'] }}" @endif
                                @if ($cell['character_limit']) maxlength="{{ $cell['character_limit'] }}" @endif
                                @if ($cell['error']) aria-invalid="true" aria-describedby="{{ $cell['id'] }}-error" @elseif ($cell['instructions']) aria-describedby="{{ $cell['id'] }}-instructions" @endif
                            >{{ $cell['value'] }}</textarea>
                        @elseif ($cell['input'] === 'select')
                            <select
                                id="{{ $cell['id'] }}"
                                name="{{ $cell['name'] }}"
                                @if ($cell['error']) aria-invalid="true" aria-describedby="{{ $cell['id'] }}-error" @elseif ($cell['instructions']) aria-describedby="{{ $cell['id'] }}-instructions" @endif
                            >
                                <option value="">{{ $cell['placeholder'] ?: __('Please select...') }}</option>
                                @foreach ($cell['options'] as $option)
                                    <option value="{{ $option['value'] }}" @selected($option['selected'])>{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        @else
                            <input
                                id="{{ $cell['id'] }}"
                                name="{{ $cell['name'] }}"
                                type="{{ $cell['input'] === 'text' ? $cell['input_type'] : $cell['input'] }}"
                                value="{{ $cell['value'] }}"
                                @if ($cell['placeholder']) placeholder="{{ $cell['placeholder'] }}" @endif
                                @if ($cell['character_limit']) maxlength="{{ $cell['character_limit'] }}" @endif
                                @if ($cell['min'] !== null) min="{{ $cell['min'] }}" @endif
                                @if ($cell['max'] !== null) max="{{ $cell['max'] }}" @endif
                                @if ($cell['step']) step="{{ $cell['step'] }}" @endif
                                @if ($cell['error']) aria-invalid="true" aria-describedby="{{ $cell['id'] }}-error" @elseif ($cell['instructions']) aria-describedby="{{ $cell['id'] }}-instructions" @endif
                            >
                        @endif
                        @if ($cell['append'])<span>{{ $cell['append'] }}</span>@endif
                        @if ($cell['error'])<p id="{{ $cell['id'] }}-error">{{ $cell['error'] }}</p>@endif
                        @if ($cell['instructions'])<p id="{{ $cell['id'] }}-instructions">{{ $cell['instructions'] }}</p>@endif
                    </div>
                @endforeach
            </fieldset>
        @endforeach
    </div>
@endif
