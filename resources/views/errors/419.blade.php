@include('errors.layout', [
    'code' => '419',
    'title' => __('Session expired'),
    'message' => __('Your session timed out before the form was submitted. Refresh the page and try again.'),
])
