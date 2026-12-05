@if ($getDescriptorStatePath())
    @once
        <script src="{{ asset('js/face-api.min.js') }}"></script>
    @endonce
@endif

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            stream: null,
            photoUrl: @js($getPhotoUrl()),
            descriptorPath: @js($getDescriptorStatePath()),
            busy: false,
            error: null,

            startCamera() {
                navigator.mediaDevices
                    .getUserMedia({
                        video: true,
                        audio: false,
                    })
                    .then((stream) => {
                        this.stream = stream;
                        this.$refs.video.srcObject = stream;
                    })
                    .catch((error) => {
                        console.error(
                            'Unable to access webcam:',
                            error
                        );

                        alert('Unable to access webcam.');
                    });
            },

            async takePhoto() {
                const video = this.$refs.video;
                const canvas = document.createElement('canvas');

                if (! video.videoWidth || ! video.videoHeight) {
                    this.error = 'The camera is not ready yet.';
                    return;
                }

                this.busy = true;
                this.error = null;
                this.photoUrl = null;
                $wire.set(@js($getStatePath()), null, false);
                if (this.descriptorPath) {
                    $wire.set(this.descriptorPath, null, false);
                }

                const scale = Math.min(1, 640 / Math.max(video.videoWidth, video.videoHeight));
                canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
                canvas.height = Math.max(1, Math.round(video.videoHeight * scale));

                canvas
                    .getContext('2d')
                    .drawImage(
                        video,
                        0,
                        0,
                        canvas.width,
                        canvas.height
                    );

                try {
                    if (this.descriptorPath) {
                        if (! window.faceapi) {
                            throw new Error('The face recognition library could not be loaded.');
                        }

                        window.rimbaFaceModels ??= Promise.all([
                            faceapi.nets.tinyFaceDetector.loadFromUri(@js(asset('models'))),
                            faceapi.nets.faceLandmark68Net.loadFromUri(@js(asset('models'))),
                            faceapi.nets.faceRecognitionNet.loadFromUri(@js(asset('models'))),
                        ]).catch((error) => {
                            window.rimbaFaceModels = null;
                            throw error;
                        });
                        await window.rimbaFaceModels;

                        const faces = await faceapi
                            .detectAllFaces(canvas, new faceapi.TinyFaceDetectorOptions())
                            .withFaceLandmarks()
                            .withFaceDescriptors();
                        if (faces.length !== 1) {
                            throw new Error('Make sure exactly one face is visible and try again.');
                        }

                        $wire.set(this.descriptorPath, Array.from(faces[0].descriptor), false);
                    }

                    const photo = canvas.toDataURL('image/jpeg', 0.85);
                    this.photoUrl = photo;
                    $wire.set(@js($getStatePath()), photo, false);
                    this.stopCamera();
                } catch (error) {
                    console.error('Unable to capture profile photo:', error);
                    this.error = error.message || 'Unable to capture the photo.';
                } finally {
                    this.busy = false;
                }
            },

            stopCamera() {
                if (! this.stream) {
                    return;
                }

                this.stream
                    .getTracks()
                    .forEach((track) => track.stop());

                this.stream = null;
            },

            clearPhoto() {
                this.stopCamera();

                this.photoUrl = null;

                $wire.set(@js($getStatePath()), null, false);
                if (this.descriptorPath) {
                    $wire.set(this.descriptorPath, null, false);
                }
            },

            destroy() {
                this.stopCamera();
            },
        }"
        class="space-y-4"
    >
        <div class="relative flex justify-center overflow-hidden rounded-lg border border-gray-300 bg-gray-50 p-2 dark:border-gray-600 dark:bg-gray-800">
            <video x-ref="video" autoplay muted playsinline x-show="stream" class="w-full max-w-md rounded-lg"></video>

            <img
                x-show="photoUrl && ! stream"
                x-bind:src="photoUrl"
                class="w-full max-w-md rounded-lg object-cover"
                alt="Profile Photo"
            />

            <div x-show="! stream && ! photoUrl" class="py-16 text-center text-gray-400 dark:text-gray-500">
                No profile photo captured
            </div>
        </div>

        <div class="flex gap-2">
            <x-filament::button type="button" x-show="! stream" x-on:click="startCamera()">
                <span x-text="photoUrl ? 'Retake Photo' : 'Start Camera'"></span>
            </x-filament::button>

            <x-filament::button
                type="button"
                color="success"
                x-show="stream"
                x-bind:disabled="busy"
                x-on:click="takePhoto()"
            >
                Capture Photo
            </x-filament::button>

            <x-filament::button
                type="button"
                color="danger"
                x-show="photoUrl || stream"
                x-bind:disabled="busy"
                x-on:click="clearPhoto()"
            >
                Clear
            </x-filament::button>
        </div>
        <p x-show="error" x-text="error" class="text-danger-600 text-sm" role="alert"></p>
    </div>
</x-dynamic-component>
