@php
    $prefix = $fieldIdPrefix ?? 'equipment-field-';
    $isStockFormOld = in_array(old('form_kind'), ['receipt', 'transfer'], true);
    $oldToken = ($equipment && !$isStockFormOld) ? old('token', $token) : $token;
@endphp
<input type="hidden" name="token" value="{{ $oldToken }}">
<div class="equipment-field-group">
    <label for="{{ $prefix }}name">Tên loại thiết bị</label>
    <input id="{{ $prefix }}name" name="name" maxlength="255" value="{{ old('name', $equipment->name ?? '') }}" required @if($autofocusName ?? false) autofocus @endif @if($errors->has('name')) aria-invalid="true" aria-describedby="{{ $prefix }}name-error" @endif>
    @error('name')<p id="{{ $prefix }}name-error" class="field-error" role="alert">{{ $message }}</p>@enderror
</div>
<div class="equipment-field-group">
    <label for="{{ $prefix }}category">Nhóm</label>
    <select id="{{ $prefix }}category" name="category_id" @if($errors->has('category_id')) aria-invalid="true" aria-describedby="{{ $prefix }}category-error" @endif>
        <option value="">Chưa phân nhóm</option>
        @foreach($categories as $category)
            <option value="{{ $category->id }}" @selected((string) old('category_id', $equipment->category_id ?? '') === (string) $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
    @error('category_id')<p id="{{ $prefix }}category-error" class="field-error" role="alert">{{ $message }}</p>@enderror
</div>
<div class="equipment-field-group">
    <label for="{{ $prefix }}specification">Thông số</label>
    <textarea id="{{ $prefix }}specification" name="specification" rows="3" maxlength="5000" @if($errors->has('specification')) aria-invalid="true" aria-describedby="{{ $prefix }}specification-error" @endif>{{ old('specification', $equipment->specification ?? '') }}</textarea>
    @error('specification')<p id="{{ $prefix }}specification-error" class="field-error" role="alert">{{ $message }}</p>@enderror
</div>
@unless($equipment)
    <div class="equipment-location-qty-row">
        <div class="equipment-field-group">
            <label for="{{ $prefix }}location">Phòng / vị trí</label>
            <select id="{{ $prefix }}location" name="location_id" required @if($errors->has('location_id')) aria-invalid="true" aria-describedby="{{ $prefix }}location-error" @endif>
                <option value="">Chọn vị trí lưu giữ</option>
                @foreach($locations as $location)
                    <option value="{{ $location->id }}" @selected((string) old('location_id') === (string) $location->id)>{{ $location->room }} / {{ $location->name }}</option>
                @endforeach
            </select>
            @error('location_id')<p id="{{ $prefix }}location-error" class="field-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="equipment-field-group">
            <label for="{{ $prefix }}quantity">Số lượng tốt ban đầu</label>
            <input id="{{ $prefix }}quantity" type="number" min="0" max="4294967295" step="1" name="quantity" value="{{ old('quantity', 0) }}" required @if($errors->has('quantity')) aria-invalid="true" aria-describedby="{{ $prefix }}quantity-error" @endif>
            @error('quantity')<p id="{{ $prefix }}quantity-error" class="field-error" role="alert">{{ $message }}</p>@enderror
        </div>
    </div>
@endunless
