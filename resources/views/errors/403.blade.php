@include('errors.layout', [
    'code' => '403',
    'title' => __('Access restricted'),
    'message' => __('Your account does not have permission to view this page or perform this action.'),
])
