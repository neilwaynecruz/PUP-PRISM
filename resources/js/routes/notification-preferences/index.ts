import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../wayfinder'
/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
export const edit = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/settings/notifications',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
edit.url = (options?: RouteQueryOptions) => {
    return edit.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
edit.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
edit.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(options),
    method: 'head',
})

    /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
    const editForm = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
        action: edit.url(options),
        method: 'get',
    })

            /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
        editForm.get = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: edit.url(options),
            method: 'get',
        })
            /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::edit
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:23
 * @route '/settings/notifications'
 */
        editForm.head = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: edit.url({
                        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                            _method: 'HEAD',
                            ...(options?.query ?? options?.mergeQuery ?? {}),
                        }
                    }),
            method: 'get',
        })
    
    edit.form = editForm
/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::update
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:68
 * @route '/settings/notifications'
 */
export const update = (options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(options),
    method: 'put',
})

update.definition = {
    methods: ["put"],
    url: '/settings/notifications',
} satisfies RouteDefinition<["put"]>

/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::update
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:68
 * @route '/settings/notifications'
 */
update.url = (options?: RouteQueryOptions) => {
    return update.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::update
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:68
 * @route '/settings/notifications'
 */
update.put = (options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(options),
    method: 'put',
})

    /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::update
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:68
 * @route '/settings/notifications'
 */
    const updateForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: update.url({
                    [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                        _method: 'PUT',
                        ...(options?.query ?? options?.mergeQuery ?? {}),
                    }
                }),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::update
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:68
 * @route '/settings/notifications'
 */
        updateForm.put = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: update.url({
                        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                            _method: 'PUT',
                            ...(options?.query ?? options?.mergeQuery ?? {}),
                        }
                    }),
            method: 'post',
        })
    
    update.form = updateForm
/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::test
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:116
 * @route '/settings/notifications/test'
 */
export const test = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: test.url(options),
    method: 'post',
})

test.definition = {
    methods: ["post"],
    url: '/settings/notifications/test',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::test
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:116
 * @route '/settings/notifications/test'
 */
test.url = (options?: RouteQueryOptions) => {
    return test.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::test
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:116
 * @route '/settings/notifications/test'
 */
test.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: test.url(options),
    method: 'post',
})

    /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::test
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:116
 * @route '/settings/notifications/test'
 */
    const testForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: test.url(options),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\Settings\NotificationPreferenceController::test
 * @see app/Http/Controllers/Settings/NotificationPreferenceController.php:116
 * @route '/settings/notifications/test'
 */
        testForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: test.url(options),
            method: 'post',
        })
    
    test.form = testForm
const notificationPreferences = {
    edit: Object.assign(edit, edit),
update: Object.assign(update, update),
test: Object.assign(test, test),
}

export default notificationPreferences