import crypto from 'node:crypto';

export function issueCsrfToken(req) {
  if (!req.session.csrfToken) req.session.csrfToken = crypto.randomBytes(32).toString('hex');
  return req.session.csrfToken;
}

export function requireCsrf(req, res, next) {
  const received = req.get('X-CSRF-Token');
  const expected = req.session.csrfToken;
  const receivedBuffer = received ? Buffer.from(received) : null;
  const expectedBuffer = expected ? Buffer.from(expected) : null;
  if (!receivedBuffer || !expectedBuffer || receivedBuffer.length !== expectedBuffer.length || !crypto.timingSafeEqual(receivedBuffer, expectedBuffer)) {
    return res.status(403).json({ success: false, message: 'Jeton de sécurité invalide.' });
  }
  next();
}

export function requireAuth(req, res, next) {
  if (!req.session.user) return res.status(401).json({ success: false, message: 'Authentification requise.' });
  req.user = req.session.user;
  next();
}

export function requireRole(...roles) {
  return (req, res, next) => {
    if (!req.user || !roles.includes(req.user.role)) return res.status(403).json({ success: false, message: 'Accès non autorisé.' });
    next();
  };
}
