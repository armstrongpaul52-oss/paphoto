<div class="mt-4 overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
    <table class="w-full text-start text-sm">
        <thead class="bg-zinc-50 text-zinc-900 dark:bg-zinc-900 dark:text-white">
            <tr>
                <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Cookie') }}</th>
                <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('What it is for') }}</th>
                <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('How long it lasts') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($cookies as $cookie)
                <tr>
                    <td class="px-4 py-3 align-top font-mono text-xs">{{ $cookie['name'] }}</td>
                    <td class="px-4 py-3 align-top">{{ $cookie['purpose'] }}</td>
                    <td class="px-4 py-3 align-top">{{ $cookie['lifetime'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
