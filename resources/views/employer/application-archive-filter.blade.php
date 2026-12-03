<label for="{{ $archiveFilterId }}" class="form-label-custom">Danh sách quản lý</label>
<select id="{{ $archiveFilterId }}" name="visibility" class="form-select-custom">
    <option value="" @selected(! $showArchived)>Chưa lưu trữ</option>
    <option value="archived" @selected($showArchived)>Đã lưu trữ</option>
</select>
