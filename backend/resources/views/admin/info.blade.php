{{--
    Tanda "i" kecil dengan keterangan fitur. Muncul saat kursor diarahkan atau saat diketuk (HP).
    Pemakaian: @include('admin.info', ['text' => 'Penjelasan singkat.', 'pos' => 'left'])
    pos opsional: 'left' (keterangan rata kanan, untuk tanda di sisi kanan layar) atau 'below' (keterangan di bawah).
--}}
<span class="info-tip {{ $pos ?? '' }}" tabindex="0" role="note" aria-label="Keterangan: {{ $text }}"
      data-tip="{{ $text }}" onclick="event.preventDefault(); event.stopPropagation(); this.focus();">i</span>
