<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Email;

class UserFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class , [
            'label' => 'Adresse Email',
            'required' => false,
            'constraints' => [
                new NotBlank(['message' => 'Veuillez entrer une adresse email.']),
                new Email(['message' => 'L\'adresse email n\'est pas valide.']),
            ],
        ])
            ->add('fullName', TextType::class , [
            'label' => 'Nom Complet',
            'required' => false,
            'constraints' => [
                new NotBlank(['message' => 'Veuillez entrer le nom complet.']),
            ],
        ])
            ->add('role', ChoiceType::class , [
            'label' => 'Rôle',
            'required' => false,
            'choices' => [
                'Étudiant' => 'Student',
                'Enseignant' => 'Instructor',
            ],
            'constraints' => [
                new NotBlank(['message' => 'Veuillez sélectionner un rôle.']),
            ],
        ]);

        if ($options['is_creation']) {
            $builder->add('plainPassword', PasswordType::class , [
                'mapped' => false,
                'label' => 'Mot de passe',
                'required' => false,
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [
                    new NotBlank(['message' => 'Veuillez entrer un mot de passe.']),
                    new Length([
                        'min' => 6,
                        'minMessage' => 'Le mot de passe doit faire au moins {{ limit }} caractères.',
                        'max' => 4096,
                    ]),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'is_creation' => false,
        ]);
    }
}
