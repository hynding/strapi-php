import { useCallback, useMemo } from 'react';
import { useFetchClient, useNotification } from '@strapi/strapi/admin';

/** The `{ error: { message } }` body of a failed admin request, or the error's own message. */
export const errorMessage = (error) => error?.response?.data?.error?.message ?? error?.message ?? 'Something went wrong';

/** A request the fetch client cancelled because its component unmounted: nothing to report. */
const isAborted = (error) => error?.name === 'AbortError' || /aborted/i.test(error?.message ?? '');

/**
 * The `/releases` admin API. Each call resolves to the response's `data` (and `meta` for lists).
 * The object keeps its identity between renders, so effects can depend on it.
 */
export const useReleasesApi = () => {
  const { get, post, put, del } = useFetchClient();

  const api = {
    list: useCallback(async (params) => (await get('/releases', { params })).data, [get]),
    findOne: useCallback(async (id) => (await get(`/releases/${id}`)).data.data, [get]),
    create: useCallback(async (body) => (await post('/releases', body)).data.data, [post]),
    update: useCallback(async (id, body) => (await put(`/releases/${id}`, body)).data.data, [put]),
    remove: useCallback(async (id) => (await del(`/releases/${id}`)).data.data, [del]),
    refresh: useCallback(async (id) => (await post(`/releases/${id}/refresh`)).data.data, [post]),
    publish: useCallback(async (id) => (await post(`/releases/${id}/publish`)).data.data, [post]),
    fromSkipped: useCallback(async (id) => (await post(`/releases/${id}/skipped-release`)).data.data, [post]),
    entries: useCallback(async (id) => (await get(`/releases/${id}/entries`)).data.data, [get]),
    addEntries: useCallback(async (id, entries) => (await post(`/releases/${id}/entries`, { entries })).data.data, [post]),
    setEntryAction: useCallback(
      async (id, entryId, action) => (await put(`/releases/${id}/entries/${entryId}`, { action })).data.data,
      [put]
    ),
    removeEntry: useCallback(async (id, entryId) => (await del(`/releases/${id}/entries/${entryId}`)).data.data, [del]),
    ofDocument: useCallback(async (params) => (await get('/releases/entries', { params })).data.data, [get]),
    settings: useCallback(async () => (await get('/releases/settings')).data.data, [get]),
    saveSettings: useCallback(async (body) => (await put('/releases/settings', body)).data.data, [put]),
  };

  return useMemo(() => api, Object.values(api));
};

/** Runs a request and shows its failure as a notification; resolves to undefined when it failed. */
export const useRequest = () => {
  const { toggleNotification } = useNotification();

  return useCallback(
    async (request, success) => {
      try {
        const result = await request();
        if (success) {
          toggleNotification({ type: 'success', message: success });
        }
        return result;
      } catch (error) {
        if (isAborted(error)) {
          return undefined;
        }
        toggleNotification({ type: 'danger', message: errorMessage(error) });
        return undefined;
      }
    },
    [toggleNotification]
  );
};
