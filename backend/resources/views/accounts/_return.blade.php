@if($returnToList ?? false)
    <input type="hidden" name="return_tab" value="{{ $invitation->account_type }}">
    <input type="hidden" name="return_q" value="">
    <input type="hidden" name="return_status" value="">
@endif
