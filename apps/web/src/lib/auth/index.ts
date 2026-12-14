/**
 * Auth barrel — FE-002, FE-004
 */
export {
  backendGetMe,
  backendGetMemberships,
  backendLogin,
  backendLogout,
  backendSelectAgency,
  backendSwitchAgency,
  clientGetMe,
  clientGetMemberships,
  clientLogin,
  clientLogout,
  clientSelectAgency,
  clientSwitchAgency,
  getBackendApiUrl,
  updateProfile,
  updateProfileLocale,
  changePassword,
  uploadAvatar,
  deleteAvatar,
} from "./api";
export { AuthProvider, useAuth } from "./context";
export { useMounted } from "./use-mounted";
export {
  clearCachedSession,
  clearSelection,
  clearSession,
  hasSession,
  loadSelection,
  loadSession,
  saveSelection,
  saveSession,
} from "./storage";
export type {
  AgencyMembership,
  AgencySelection,
  ApiErrorPayload,
  ApiErrorResponse,
  AuthAgency,
  AuthSession,
  AuthUser,
  BackendInvitationOnly,
  BackendSession,
  LoginError,
  LoginRequest,
  LoginResponse,
  LoginResult,
  MeResponse,
  MembershipsResponse,
  SessionResponse,
  SessionResult,
} from "./types";
export {
  INVITATION_TOKEN_STORAGE_KEY,
  SELECTION_STORAGE_KEY,
  TOKEN_STORAGE_KEY,
} from "./types";
