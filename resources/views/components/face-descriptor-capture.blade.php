<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.entangle(@js($getStatePath())),

            stream: null,
            busy: false,
            cameraActive: false,
            captured: false,
            error: null,
            status: 'Camera not started',

            modelsUrl: @js($getModelsUrl()),
            minimumDetectionScore: @js($getMinimumDetectionScore()),
            consistencyThreshold: @js($getConsistencyThreshold()),

            async ensureModels() {
                if (! window.faceapi) {
                    throw new Error(
                        'The face recognition library is unavailable.'
                    )
                }

                window.rimbaWhoFaceModels ??= Promise.all([
                    faceapi.nets.tinyFaceDetector.loadFromUri(
                        this.modelsUrl
                    ),
                    faceapi.nets.faceLandmark68Net.loadFromUri(
                        this.modelsUrl
                    ),
                    faceapi.nets.faceRecognitionNet.loadFromUri(
                        this.modelsUrl
                    ),
                ]).catch((error) => {
                    window.rimbaWhoFaceModels = null

                    throw error
                })

                await window.rimbaWhoFaceModels
            },

            async startCamera() {
                this.error = null
                this.status = 'Loading recognition models...'
                this.captured = false
                this.state = null

                try {
                    await this.ensureModels()

                    this.status = 'Requesting camera access...'

                    this.stream =
                        await navigator.mediaDevices.getUserMedia({
                            video: {
                                facingMode: 'user',
                                width: { ideal: 640 },
                                height: { ideal: 480 },
                            },
                            audio: false,
                        })

                    this.$refs.video.srcObject = this.stream

                    await new Promise((resolve) => {
                        if (this.$refs.video.readyState >= 1) {
                            resolve()

                            return
                        }

                        this.$refs.video.onloadedmetadata = resolve
                    })

                    await this.$refs.video.play()

                    this.cameraActive = true
                    this.status =
                        'Camera ready. Look directly at the camera.'
                } catch (error) {
                    console.error(error)

                    this.stopCamera()

                    this.error =
                        error?.message
                        ?? 'Unable to start the camera.'

                    this.status = 'Camera unavailable'
                }
            },

            async detectSingleFace() {
                const detections = await faceapi
                    .detectAllFaces(
                        this.$refs.video,
                        new faceapi.TinyFaceDetectorOptions({
                            inputSize: 320,
                            scoreThreshold: 0.50,
                        }),
                    )
                    .withFaceLandmarks()
                    .withFaceDescriptors()

                if (detections.length === 0) {
                    throw new Error(
                        'No face detected. Face the camera and try again.'
                    )
                }

                if (detections.length > 1) {
                    throw new Error(
                        'More than one face was detected.'
                    )
                }

                const detection = detections[0]

                if (
                    detection.detection.score
                    < this.minimumDetectionScore
                ) {
                    throw new Error(
                        'Face detection quality is too low. Improve the lighting and try again.'
                    )
                }

                return detection
            },

            async capture() {
                if (! this.cameraActive || this.busy) {
                    return
                }

                this.busy = true
                this.error = null
                this.state = null
                this.status = 'Scanning face...'

                try {
                    const first = await this.detectSingleFace()

                    this.status =
                        'Hold still while the second scan is taken...'

                    await new Promise(
                        (resolve) => setTimeout(resolve, 650)
                    )

                    const second = await this.detectSingleFace()

                    const consistency =
                        faceapi.euclideanDistance(
                            first.descriptor,
                            second.descriptor,
                        )

                    if (
                        consistency > this.consistencyThreshold
                    ) {
                        throw new Error(
                            'The two scans were inconsistent. Hold still and try again.'
                        )
                    }

                    const averagedDescriptor =
                        Array.from(first.descriptor).map(
                            (value, index) =>
                                (
                                    value
                                    + second.descriptor[index]
                                ) / 2,
                        )

                    this.state = {
                        descriptor: averagedDescriptor,
                        captured_at: new Date().toISOString(),
                    }

                    this.captured = true
                    this.status = 'Face captured successfully'

                    this.stopCamera()
                } catch (error) {
                    console.error(error)

                    this.error =
                        error?.message
                        ?? 'Unable to capture the face.'

                    this.status = 'Scan failed'
                    this.state = null
                } finally {
                    this.busy = false
                }
            },

            clearCapture() {
                this.stopCamera()

                this.state = null
                this.captured = false
                this.error = null
                this.status = 'Camera not started'
            },

            stopCamera() {
                if (this.stream) {
                    this.stream
                        .getTracks()
                        .forEach((track) => track.stop())
                }

                this.stream = null
                this.cameraActive = false

                if (this.$refs.video) {
                    this.$refs.video.srcObject = null
                }
            },

            destroy() {
                this.stopCamera()
            },
        }"
        class="space-y-4"
    >
        <div class="relative overflow-hidden rounded-xl border border-gray-300 bg-black dark:border-gray-700">
            <video
                x-ref="video"
                x-show="cameraActive"
                autoplay
                muted
                playsinline
                class="aspect-video w-full scale-x-[-1] object-cover"
            ></video>

            <div
                x-show="! cameraActive"
                class="flex aspect-video w-full items-center justify-center bg-gray-950 text-sm text-gray-300"
            >
                <span x-text="captured ? 'Face scan captured' : 'Camera preview'"></span>
            </div>

            <div x-show="cameraActive" class="pointer-events-none absolute inset-0 flex items-center justify-center">
                <div class="h-52 w-40 rounded-[50%] border-2 border-white/70"></div>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <x-filament::button type="button" x-show="! cameraActive" x-bind:disabled="busy" x-on:click="startCamera()">
                <span x-text="captured ? 'Capture Again' : 'Start Camera'"></span>
            </x-filament::button>

            <x-filament::button
                type="button"
                color="success"
                x-show="cameraActive"
                x-bind:disabled="busy"
                x-on:click="capture()"
            >
                <span x-text="busy ? 'Scanning...' : 'Capture Face'"></span>
            </x-filament::button>

            <x-filament::button
                type="button"
                color="gray"
                x-show="cameraActive || captured"
                x-bind:disabled="busy"
                x-on:click="clearCapture()"
            >
                Clear
            </x-filament::button>
        </div>

        <p
            class="text-sm"
            x-bind:class="captured ? 'text-success-600' : 'text-gray-500 dark:text-gray-400'"
            x-text="status"
        ></p>

        <p x-show="error" x-text="error" class="text-danger-600 text-sm" role="alert"></p>
    </div>
</x-dynamic-component>
