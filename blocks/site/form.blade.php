<label for='title' class='form-label'>{{__('messages.Title')}}</label>
<input type='text' name='title' value='{{ $title ?? '' }}' class='form-control' maxlength='255' required />

<label for='link' class='form-label'>{{__('messages.URL')}}</label>
<input type='url' name='link' value='{{ $link ?? '' }}' class='form-control' maxlength='255' required />

<label for='summary' class='form-label'>Description</label>
<input type='text' name='summary' value='{{ $summary ?? '' }}' class='form-control' maxlength='255' />
