@forelse ($profileDefinitions as $definition)
    @php($profile = $definition['profile'])
    <section class="panel panel-default legacy-workflow-profile" data-profile-id="{{ $profile->id }}">
        <div class="panel-heading">
            <label class="legacy-workflow-profile__toggle">
                <input type="checkbox"
                       name="legacy_profile_ids[]"
                       value="{{ $profile->id }}"
                       class="js-legacy-workflow-profile"
                       aria-label="{{ trans('tests.legacy_select_profile', ['profile' => $profile->name]) }}">
                <span>
                    <strong>{{ $profile->name }}</strong>
                    <span class="help-block">
                        {{ trans('tests.legacy_profile_steps_included', ['count' => $definition['items']->count()]) }}
                    </span>
                </span>
            </label>
        </div>
    </section>
@empty
    <div class="alert alert-info">{{ trans('tests.legacy_no_items') }}</div>
@endforelse
