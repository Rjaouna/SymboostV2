import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import multer from 'multer';
import { config } from '../server/config.js';

const imageTypes = new Map([
  ['image/jpeg', '.jpg'],
  ['image/png', '.png'],
  ['image/webp', '.webp'],
]);

fs.mkdirSync(config.uploadPath, { recursive: true });

const storage = multer.diskStorage({
  destination: (_req, _file, callback) => callback(null, config.uploadPath),
  filename: (_req, file, callback) => callback(null, `${crypto.randomUUID()}${imageTypes.get(file.mimetype)}`),
});

const uploader = multer({
  storage,
  limits: { fileSize: 5 * 1024 * 1024, files: 1 },
  fileFilter: (_req, file, callback) => callback(null, imageTypes.has(file.mimetype)),
});

export const optionalImage = (fieldName) => (req, res, next) => uploader.single(fieldName)(req, res, (error) => {
  if (error) return res.status(422).json({ success: false, message: error.code === 'LIMIT_FILE_SIZE' ? 'L’image ne doit pas dépasser 5 Mo.' : 'Format d’image non autorisé. Utilisez JPG, PNG ou WebP.' });
  next();
});

export function removeUploadedFile(file) {
  if (file?.path) fs.rmSync(file.path, { force: true });
}

export function uploadFilePath(filename) {
  return path.join(config.uploadPath, filename);
}
