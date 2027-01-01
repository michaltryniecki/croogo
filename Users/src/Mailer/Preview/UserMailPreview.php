<?php

namespace Croogo\Users\Mailer\Preview;

use DebugKit\Mailer\MailPreview;

class UserMailPreview extends MailPreview
{

    public function resetPassword()
    {
        $user = $this->fetchTable('Croogo/Users.Users')->get(1);
        if (empty($user->email)) {
            $user->email = 'test@example.org';
            $user->clean();
        }

        return $this->getMailer('Croogo/Users.User')
            ->resetPassword($user);
    }

    public function registrationActivation()
    {
        $user = $this->fetchTable('Croogo/Users.Users')->get(1);
        if (empty($user->email)) {
            $user->email = 'test@example.org';
            $user->clean();
        }

        return $this->getMailer('Croogo/Users.User')
            ->registrationActivation($user);
    }
}
