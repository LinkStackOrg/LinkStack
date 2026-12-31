<?php

/**
 * Handles the logic for "site" link type: a link card with a description.
 *
 * @param \Illuminate\Http\Request $request The incoming request.
 * @param mixed $linkType The link type information.
 * @return array The prepared link data.
 */
function handleLinkType($request, $linkType) {

    $rules = [
        'title' => ['required', 'string', 'max:255'],
        'link' => ['required', 'url', 'regex:/^https?:\/\//i', 'max:255'],
        'summary' => ['nullable', 'string', 'max:255'],
    ];

    $linkData = [
        'title' => $request->title,
        'link' => $request->link,
        'button_id' => "1",
        // Not a column on the links table, so LinkStack stores it in type_params
        'summary' => $request->summary,
        'soon' => $request->boolean('soon'),
    ];

    return ['rules' => $rules, 'linkData' => $linkData];
}
