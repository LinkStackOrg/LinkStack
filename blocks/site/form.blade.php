<label for='title' class='form-label'>{{__('messages.Title')}}</label>
<input type='text' name='title' value='{{ $title ?? '' }}' class='form-control' maxlength='255' required />

<label for='link' class='form-label'>{{__('messages.URL')}}</label>
<input type='url' name='link' value='{{ $link ?? '' }}' class='form-control' maxlength='255' required />

<label for='summary' class='form-label'>Description</label>
<input type='text' name='summary' value='{{ $summary ?? '' }}' class='form-control' maxlength='255' />

<div class="custom-control custom-checkbox m-2">
    <input type="checkbox" class="custom-control-input" value="1" name="soon" id="soon" @if(!empty($soon)) checked @endif>
    <label class="custom-control-label" for="soon">Coming soon (show the card without a link)</label>
</div>
