@php($required = $required ?? false)

<div x-data="{
        drawing: false,
        hasDrawing: false,
        ctx: null,
        init() {
            this.ctx = this.$refs.canvas.getContext('2d');
            this.ctx.strokeStyle = '#1e293b';
            this.ctx.lineWidth = 2.5;
            this.ctx.lineCap = 'round';
        },
        point(e) {
            const rect = this.$refs.canvas.getBoundingClientRect();
            const x = (e.touches ? e.touches[0].clientX : e.clientX) - rect.left;
            const y = (e.touches ? e.touches[0].clientY : e.clientY) - rect.top;
            return { x, y };
        },
        start(e) {
            this.drawing = true;
            const p = this.point(e);
            this.ctx.beginPath();
            this.ctx.moveTo(p.x, p.y);
        },
        move(e) {
            if (! this.drawing) return;
            const p = this.point(e);
            this.ctx.lineTo(p.x, p.y);
            this.ctx.stroke();
        },
        end() {
            if (! this.drawing) return;
            this.drawing = false;
            this.hasDrawing = true;
            this.$refs.canvas.toBlob(blob => {
                const file = new File([blob], 'signature.png', { type: 'image/png' });
                const dt = new DataTransfer();
                dt.items.add(file);
                this.$refs.fileInput.files = dt.files;
            });
        },
        clear() {
            this.ctx.clearRect(0, 0, this.$refs.canvas.width, this.$refs.canvas.height);
            this.hasDrawing = false;
            this.$refs.fileInput.value = '';
        },
     }" x-init="init()">
    <label class="form-label">{{ $label }} @if($required)<span class="text-rose-500">*</span>@endif</label>
    <canvas x-ref="canvas" width="500" height="160" class="w-full border-2 border-dashed border-slate-300 rounded-xl bg-slate-50 touch-none"
            @mousedown="start($event)" @mousemove="move($event)" @mouseup="end()" @mouseleave="end()"
            @touchstart.prevent="start($event)" @touchmove.prevent="move($event)" @touchend.prevent="end()"></canvas>
    <input type="file" name="{{ $field }}" x-ref="fileInput" accept="image/png" class="hidden">
    <button type="button" @click="clear()" class="btn-secondary btn-sm mt-2">
        <i class="fa-solid fa-eraser"></i>
        {{ __('maintenance.signature_clear') }}
    </button>
    @error($field)<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
</div>
