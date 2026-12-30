import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../../../../wayfinder'
/**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
 */
export const edit = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/settings/security',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
 */
edit.url = (options?: RouteQueryOptions) => {
    return edit.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
 */
edit.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
 */
edit.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(options),
    method: 'head',
})

    /**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
 */
    const editForm = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
        action: edit.url(options),
        method: 'get',
    })

            /**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
 */
        editForm.get = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: edit.url(options),
            method: 'get',
        })
            /**
* @see \App\Http\Controllers\Settings\SecurityController::edit
 * @see app/Http/Controllers/Settings/SecurityController.php:38
 * @route '/settings/security'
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
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
export const setupData = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: setupData.url(options),
    method: 'get',
})

setupData.definition = {
    methods: ["get","head"],
    url: '/settings/security/two-factor/setup-data',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
setupData.url = (options?: RouteQueryOptions) => {
    return setupData.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
setupData.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: setupData.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
setupData.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: setupData.url(options),
    method: 'head',
})

    /**
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
    const setupDataForm = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
        action: setupData.url(options),
        method: 'get',
    })

            /**
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
        setupDataForm.get = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: setupData.url(options),
            method: 'get',
        })
            /**
* @see \App\Http\Controllers\Settings\SecurityController::setupData
 * @see app/Http/Controllers/Settings/SecurityController.php:69
 * @route '/settings/security/two-factor/setup-data'
 */
        setupDataForm.head = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: setupData.url({
                        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                            _method: 'HEAD',
                            ...(options?.query ?? options?.mergeQuery ?? {}),
                        }
                    }),
            method: 'get',
        })
    
    setupData.form = setupDataForm
/**
* @see \App\Http\Controllers\Settings\SecurityController::update
 * @see app/Http/Controllers/Settings/SecurityController.php:88
 * @route '/settings/password'
 */
export const update = (options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(options),
    method: 'put',
})

update.definition = {
    methods: ["put"],
    url: '/settings/password',
} satisfies RouteDefinition<["put"]>

/**
* @see \App\Http\Controllers\Settings\SecurityController::update
 * @see app/Http/Controllers/Settings/SecurityController.php:88
 * @route '/settings/password'
 */
update.url = (options?: RouteQueryOptions) => {
    return update.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\SecurityController::update
 * @see app/Http/Controllers/Settings/SecurityController.php:88
 * @route '/settings/password'
 */
update.put = (options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(options),
    method: 'put',
})

    /**
* @see \App\Http\Controllers\Settings\SecurityController::update
 * @see app/Http/Controllers/Settings/SecurityController.php:88
 * @route '/settings/password'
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
* @see \App\Http\Controllers\Settings\SecurityController::update
 * @see app/Http/Controllers/Settings/SecurityController.php:88
 * @route '/settings/password'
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
* @see \App\Http\Controllers\Settings\SecurityController::destroyOtherSessions
 * @see app/Http/Controllers/Settings/SecurityController.php:108
 * @route '/settings/security/sessions'
 */
export const destroyOtherSessions = (options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroyOtherSessions.url(options),
    method: 'delete',
})

destroyOtherSessions.definition = {
    methods: ["delete"],
    url: '/settings/security/sessions',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\Settings\SecurityController::destroyOtherSessions
 * @see app/Http/Controllers/Settings/SecurityController.php:108
 * @route '/settings/security/sessions'
 */
destroyOtherSessions.url = (options?: RouteQueryOptions) => {
    return destroyOtherSessions.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\Settings\SecurityController::destroyOtherSessions
 * @see app/Http/Controllers/Settings/SecurityController.php:108
 * @route '/settings/security/sessions'
 */
destroyOtherSessions.delete = (options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroyOtherSessions.url(options),
    method: 'delete',
})

    /**
* @see \App\Http\Controllers\Settings\SecurityController::destroyOtherSessions
 * @see app/Http/Controllers/Settings/SecurityController.php:108
 * @route '/settings/security/sessions'
 */
    const destroyOtherSessionsForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: destroyOtherSessions.url({
                    [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                        _method: 'DELETE',
                        ...(options?.query ?? options?.mergeQuery ?? {}),
                    }
                }),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\Settings\SecurityController::destroyOtherSessions
 * @see app/Http/Controllers/Settings/SecurityController.php:108
 * @route '/settings/security/sessions'
 */
        destroyOtherSessionsForm.delete = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: destroyOtherSessions.url({
                        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                            _method: 'DELETE',
                            ...(options?.query ?? options?.mergeQuery ?? {}),
                        }
                    }),
            method: 'post',
        })
    
    destroyOtherSessions.form = destroyOtherSessionsForm
const SecurityController = { edit, setupData, update, destroyOtherSessions }

export default SecurityController