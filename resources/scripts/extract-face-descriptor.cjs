'use strict';

const fs = require('node:fs/promises');
const path = require('node:path');
const canvas = require('@napi-rs/canvas');
const faceapi = require('../assets/face-api.min.js');

faceapi.env.monkeyPatch({
    Canvas: canvas.Canvas,
    Image: canvas.Image,
    ImageData: canvas.ImageData,
    createCanvasElement: () => canvas.createCanvas(1, 1),
    readFile: async (filename) =>
        Buffer.from(Uint8Array.from(await fs.readFile(filename)).buffer),
});

async function main() {
    const minimumScore = Number(process.argv[2]);
    if (!Number.isFinite(minimumScore) || minimumScore < 0 || minimumScore > 1) {
        throw new Error('Invalid face detection score.');
    }

    const models = path.join(__dirname, '../assets/models');
    await Promise.all([
        faceapi.nets.tinyFaceDetector.loadFromDisk(models),
        faceapi.nets.faceLandmark68Net.loadFromDisk(models),
        faceapi.nets.faceRecognitionNet.loadFromDisk(models),
    ]);

    const imageBytes = await new Promise((resolve, reject) => {
        const chunks = [];
        process.stdin.on('data', (chunk) => chunks.push(chunk));
        process.stdin.on('end', () => resolve(Buffer.concat(chunks)));
        process.stdin.on('error', reject);
    });
    const image = await canvas.loadImage(imageBytes);
    const surface = canvas.createCanvas(image.width, image.height);
    surface.getContext('2d').drawImage(image, 0, 0);

    const faces = await faceapi.detectAllFaces(
        surface,
        new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }),
    ).withFaceLandmarks().withFaceDescriptors();

    if (faces.length !== 1) {
        throw new Error(`Expected exactly one face; detected ${faces.length}.`);
    }
    if (faces[0].detection.score < minimumScore) {
        throw new Error('Face detection quality is too low.');
    }

    process.stdout.write(JSON.stringify(Array.from(faces[0].descriptor)));
}

main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
});
