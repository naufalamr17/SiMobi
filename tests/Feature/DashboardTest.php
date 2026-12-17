<?php

test('dashboard counts assigned work across MLP and EMAS and excludes unassigned staff', function (): void {
    $owner = staffMember(1, ['submit']);
    staffMember(2, ['submit'], $owner);
    $actor = staffMember(1, ['approve']);
    staffMember(2, ['approve'], $actor);
    assignedTicket($owner, $actor);
    assignedTicket($owner, $actor, 2);
    $this->actingAs($actor)->get('/dashboard')->assertOk()->assertSee('Passenger')->assertSee('EMAS')->assertViewHas('tasks', fn ($rows) => $rows->total() === 2);
    $this->actingAs(staffMember(2, ['approve']))->get('/dashboard')->assertDontSee('Passenger')->assertSee('no open assignments');
});
